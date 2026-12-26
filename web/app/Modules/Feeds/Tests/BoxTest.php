<?php

declare(strict_types=1);

namespace App\Modules\Feeds\Tests;

use App\Models\User;
use App\Modules\Feeds\Connection;
use App\Modules\Listings\Listing;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Storage::fake('local');
    $this->folder = sys_get_temp_dir().'/box-'.Str::random(8);
    config(['feeds.folder' => $this->folder, 'feeds.door_key' => $this->key = str_repeat('k', 40)]);
    app(Features::class)->change('feeds.self-service', Audience::Everyone, 'test');
    $make = function (string $name): array {
        $owner = User::factory()->create();
        $agency = Agency::query()->create(['name' => $name, 'owner_id' => $owner->id]);
        $owner->forceFill(['last_role' => (string) app(People::class)->add($owner, Role::Agency, $agency, 'active')->id])->save();

        return [$owner, Connection::query()->create(['agency_id' => $agency->id, 'crm' => 'eagle', 'code' => Connection::newCode()])];
    };
    [$this->owner, $this->link] = $make('Bay Realty');
    [$this->other, $this->their] = $make('Hill Homes');
    $this->door = fn (string $user, string $password, ?string $key = null) => $this->postJson('/feeds-door?key='.($key ?? $this->key), ['username' => $user, 'password' => $password, 'protocol' => 'FTP']);
    $this->open = fn (): string => $this->actingAs($this->owner)->post("/crm/{$this->link->id}/box")->assertSessionHasNoErrors()->getSession()->get('box')['password'];
    $this->home = fn (string $code): string => '<?xml version="1.0"?><propertyList><residential modTime="2027-01-01-10:00:00" status="current"><agentID>'.$code.'</agentID><uniqueID>A1</uniqueID><address><streetNumber>1</streetNumber><street>Bay Road</street><suburb>Geelong</suburb><state>VIC</state><postcode>3220</postcode></address><category name="House"/></residential></propertyList>';
});

afterEach(fn () => File::deleteDirectory($this->folder));

it('gives an agency its own account, and shows the password once', function (): void {
    $this->actingAs($this->owner)->post("/crm/{$this->link->id}/box")->assertStatus(422);
    app(Settings::class)->set('feeds.server', 'ftp.example.test', 'test');
    $password = ($this->open)();
    $user = $this->link->refresh()->box_user;
    $this->get('/crm')->assertInertia(fn ($page) => $page->where('server', 'ftp.example.test')->where('connections.0.box.user', $user)->where('connections.0.box.password', $password));
    $this->get('/crm')->assertInertia(fn ($page) => $page->where('connections.0.box.password', null)->missing('connections.0.box_password'));
    ($this->door)($user, $password)->assertOk()->assertJson(['username' => $user, 'home_dir' => "{$this->folder}/box/{$this->link->id}"])->assertJsonMissing(['download']);
    $this->actingAs($this->other)->post("/crm/{$this->link->id}/box")->assertNotFound();

    // A new password ends the old one.
    $new = ($this->open)();
    ($this->door)($user, $password)->assertForbidden();
    ($this->door)($user, $new)->assertOk();
});

it('lets nobody in without the right key, name and password', function (): void {
    app(Settings::class)->set('feeds.server', 'ftp.example.test', 'test');
    $password = ($this->open)();
    $user = $this->link->refresh()->box_user;
    ($this->door)($user, $password, 'wrong')->assertNotFound();
    ($this->door)($user, '')->assertForbidden();
    ($this->door)('nobody', $password)->assertForbidden();
    $this->link->pause('agency');
    ($this->door)($user, $password)->assertForbidden();
    config(['feeds.door_key' => null]);
    ($this->door)($user, $password, '')->assertNotFound();
});

it('reads a file in their folder as theirs, whatever code is in it', function (): void {
    app(Settings::class)->set('feeds.server', 'ftp.example.test', 'test');
    ($this->open)();
    $place = "{$this->folder}/box/{$this->link->id}";
    file_put_contents("{$place}/home.xml", ($this->home)('OLDCODE'));
    file_put_contents("{$place}/new.xml", ($this->home)('OLDCODE'));
    // A code of another agency in it proves nothing about that agency.
    file_put_contents("{$place}/trick.xml", str_replace('A1', 'B1', ($this->home)($this->their->code)));
    file_put_contents("{$place}/list.txt", 'x');
    touch("{$place}/home.xml", time() - 60);
    touch("{$place}/trick.xml", time() - 60);
    touch("{$place}/list.txt", time() - 8 * 86400);
    $this->artisan('feeds:collect');
    expect(Listing::query()->pluck('agency_id', 'external_id')->all())->toBe(['A1' => $this->link->agency_id])->and(array_map(basename(...), glob("{$place}/*") ?: []))->toBe(['list.txt', 'new.xml']);
    $this->artisan('feeds:clean-up');
    expect(array_map(basename(...), glob("{$place}/*") ?: []))->toBe(['new.xml']);
});

it('opens for agencies once our server is ready, and shows their calendar on the same page', function (): void {
    app(Features::class)->change('inspections.on', Audience::Everyone, 'test');
    $this->artisan('feeds:server', ['name' => 'not a name'])->assertFailed();
    $this->actingAs($this->owner)->get('/crm')->assertInertia(fn ($page) => $page->where('server', null));
    $this->artisan('feeds:server', ['name' => 'stage.example.test', 'ftp' => 2121, 'sftp' => 2022])->assertSuccessful();
    $this->get('/crm')->assertInertia(fn ($page) => $page->where('server', 'stage.example.test')->where('ports', ['ftp' => 2121, 'sftp' => 2022])->where('calendar.link', fn (string $link): bool => str_ends_with($link, '.ics')));
});
