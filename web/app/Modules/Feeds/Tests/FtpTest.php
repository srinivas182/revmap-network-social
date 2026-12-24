<?php

declare(strict_types=1);

namespace App\Modules\Feeds\Tests;

use App\Models\User;
use App\Modules\Feeds\Connection;
use App\Modules\Feeds\FtpFolder;
use App\Modules\Feeds\FtpLogin;
use App\Modules\Feeds\FtpProblem;
use App\Modules\Feeds\RemoteFolder;
use App\Modules\Listings\Listing;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Stands in for a server: folder => name => [what is in it, when]. */
final class FakeFolder implements RemoteFolder
{
    /** @var array<string, array<string, array{string, int}>> */
    public static array $files = [];

    public static ?string $password = 'right';

    /** @var list<string> */
    public static array $read = [];

    public function files(FtpLogin $login): array
    {
        $login->password === self::$password || throw FtpProblem::login();
        $files = self::$files[$login->folder] ?? throw FtpProblem::folder();

        return collect($files)->map(fn (array $one, string $name): array => ['name' => $name, 'mark' => strlen($one[0])."-{$one[1]}", 'at' => $one[1]])->sortBy('at')->values()->all();
    }

    public function read(FtpLogin $login, string $name): string
    {
        self::$read[] = $name;

        return self::$files[$login->folder][$name][0];
    }

    public function print(FtpLogin $login): ?string
    {
        return $login->way === 'sftp' ? 'key' : null;
    }
}

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('media');
    app(Features::class)->change('feeds.self-service', Audience::Everyone, 'test');
    app()->bind(RemoteFolder::class, FakeFolder::class);
    FakeFolder::$read = [];
    FakeFolder::$password = 'right';
    $this->owner = User::factory()->create();
    $agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    $member = app(People::class)->add($this->owner, Role::Agency, $agency, 'active');
    $this->owner->forceFill(['last_role' => (string) $member->id])->save();
    $this->home = fn (string $id, string $price, string $time): string => "<propertyList><residential modTime=\"{$time}\" status=\"current\"><agentID>OLD-CODE</agentID><uniqueID>{$id}</uniqueID><category name=\"House\"/><price>{$price}</price><address><streetNumber>{$id}</streetNumber><street>Bay Road</street><suburb>Geelong</suburb><state>VIC</state><postcode>3220</postcode></address><headline>A home</headline></residential></propertyList>";
    $ago = now()->subHour()->getTimestamp();
    FakeFolder::$files = ['/out' => ['b.xml' => [($this->home)('1', '600000', '2026-12-20-11:00:00'), $ago + 60], 'a.xml' => [($this->home)('1', '500000', '2026-12-20-10:00:00'), $ago]], '/photos' => ['x.xml' => ['<html>no</html>', $ago]], '/new' => []];
    $this->form = ['way' => 'ftp', 'host' => 'ftp.example.test', 'port' => 21, 'user' => 'bay', 'password' => 'right', 'folder' => '/out', 'save' => true];
    // Eagle is not open yet, and its FTP folder still works.
    $this->actingAs($this->owner)->post('/crm', ['crm' => 'eagle', 'by_file' => true]);
    $this->link = Connection::query()->sole();
    $this->put = fn (array $with = []) => $this->put("/crm/{$this->link->id}/ftp", [...$this->form, ...$with]);
});

it('tests without saving, then saves and brings in the homes in order', function (): void {
    ($this->put)(['save' => false])->assertSessionHas('message', 'The connection works. 2 files found, with 1 home in the newest one.');
    expect($this->link->refresh()->ftp)->toBeNull()->and(Listing::query()->count())->toBe(0);

    ($this->put)()->assertSessionHasNoErrors();
    expect(Listing::query()->sole()->price)->toBe(600000)
        ->and(DB::table('feed_connections')->value('ftp'))->not->toContain('example.test')
        ->and(DB::table('audit_log')->get()->toJson())->not->toContain('"right"');
    $this->get('/crm')->assertInertia(fn ($page) => $page->where('connections.0.collectsFrom', 'ftp.example.test')->where('connections.0.ftp.user', 'bay')->missing('connections.0.ftp.password'));

    FakeFolder::$read = [];
    $this->artisan('feeds:collect-addresses');
    expect(FakeFolder::$read)->toBe([]);
    FakeFolder::$files['/out']['a.xml'] = [($this->home)('2', '700000', '2026-12-21-10:00:00'), now()->subMinute()->getTimestamp()];
    FakeFolder::$files['/out']['c.xml'] = [($this->home)('3', '700000', '2026-12-21-10:00:00'), now()->getTimestamp()];
    $this->artisan('feeds:collect-addresses');
    // c.xml may still be on its way, so it waits.
    expect(FakeFolder::$read)->toBe(['a.xml'])->and(Listing::query()->count())->toBe(2);
});

it('says in plain words what is wrong, next to the right box', function (array $with, string $field, string $words): void {
    ($this->put)($with)->assertSessionHasErrors([$field => $words]);
    expect($this->link->refresh()->ftp)->toBeNull();
})->with([
    [['password' => 'wrong'], 'password', 'The server is there, but it refused the user name or password.'],
    [['folder' => '/nothing'], 'folder', 'We could not open this folder. Check its name, or leave it empty.'],
    [['folder' => '/photos'], 'folder', 'The newest file in this folder is not a ReaXML file. Check the folder.'],
    [['host' => 'ftp://x.test/a'], 'host', 'Only the server name, such as ftp.yourcrm.com.au'],
    [['password' => ''], 'password', 'Type the FTP password.'],
]);

it('lets the agency change the server, and never sends a saved password to a new one', function (): void {
    ($this->put)();
    ($this->put)(['password' => '', 'folder' => '/new'])->assertSessionHasNoErrors();
    expect($this->link->refresh()->ftp)->toMatchArray(['folder' => '/new', 'password' => 'right']);
    ($this->put)(['password' => '', 'host' => 'other.example.test'])->assertSessionHasErrors(['password' => 'The server is new, so please type the password again.']);
    ($this->put)(['host' => 'other.example.test', 'way' => 'sftp', 'port' => 22])->assertSessionHasNoErrors();
    expect($this->link->refresh()->ftp)->toMatchArray(['host' => 'other.example.test', 'print' => 'key']);
});

it('tells the agency when the password stops working', function (): void {
    ($this->put)();
    FakeFolder::$password = 'changed';
    $this->artisan('feeds:collect-addresses');
    expect($this->link->refresh()->collect_problem)->toBe('The server is there, but it refused the user name or password.')->and($this->link->collect_fails)->toBe(1);
    $this->actingAs(User::factory()->create())->put("/crm/{$this->link->id}/ftp", $this->form)->assertNotFound();
});

it('refuses a server inside our own network', function (string $host): void {
    expect(fn () => (new FtpFolder)->files(new FtpLogin('ftp', $host, 21, 'a', 'b')))->toThrow(FtpProblem::class, 'This server is not allowed.')
        ->and(fn () => (new FtpFolder)->files(new FtpLogin('sftp', $host, 22, 'a', 'b')))->toThrow(FtpProblem::class, 'This server is not allowed.');
})->with(['127.0.0.1', '10.0.0.5', '169.254.169.254']);

it('reads the lists of new and old servers', function (): void {
    expect(FtpFolder::newLine('type=file;size=12;modify=20261224101112; a b.xml'))->toBe(['name' => 'a b.xml', 'mark' => '12-20261224101112', 'at' => 1798107072])
        ->and(FtpFolder::newLine('type=dir;modify=20261224101112; x.xml'))->toBeNull()
        ->and(FtpFolder::oldLine('-rw-r--r--   1 u g      345 Jan 05  2026 my home.xml'))->toMatchArray(['name' => 'my home.xml', 'mark' => '345-Jan 05 2026'])
        ->and(FtpFolder::oldLine('12-24-26  10:11AM   99 a.xml'))->toMatchArray(['name' => 'a.xml', 'at' => 1798107060])
        ->and(FtpFolder::oldLine('drwxr-xr-x 2 u g 4096 Jan 05 10:00 old'))->toBeNull();
});
