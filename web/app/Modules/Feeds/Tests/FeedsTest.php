<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Feeds\Connection;
use App\Modules\Feeds\Inbox;
use App\Modules\Feeds\Item;
use App\Modules\Feeds\Message;
use App\Modules\Feeds\ReaXml;
use App\Modules\Feeds\RunLane;
use App\Modules\Listings\Contracts\ListingIntake;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Media;
use App\Modules\Listings\Status;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('media');
    Http::fake();
    $this->connect = function (string $code): Connection {
        $owner = User::factory()->create();
        $agency = Agency::query()->create(['name' => "Agency {$code}", 'owner_id' => $owner->id]);
        app(People::class)->add($owner, Role::Agency, $agency, 'active');

        return Connection::query()->create(['agency_id' => $agency->id, 'crm' => 'eagle', 'code' => $code, 'token_hash' => hash('sha256', str_pad($code, 48, 'x'))]);
    };
});

function sample(string $name): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/reaxml/{$name}.xml"));
}

function send(string $xml): void
{
    app(Inbox::class)->take($xml, 'by-hand');
}

function change(string $time, string $inside, string $status = 'current'): string
{
    return "<propertyList><residential modTime=\"{$time}\" status=\"{$status}\"><agentID>SAMPLE1</agentID><uniqueID>R100</uniqueID>{$inside}</residential></propertyList>";
}

it('reads a full home the way a CRM sends it', function (): void {
    ($this->connect)('SAMPLE1');
    send(sample('residential'));
    $home = Listing::query()->sole();

    expect($home->only(['unit', 'street_number', 'street', 'suburb', 'state', 'postcode', 'price', 'price_text', 'beds', 'baths', 'cars', 'land_m2', 'category', 'headline', 'authority']))->toBe([
        'unit' => '2', 'street_number' => '12', 'street' => 'Sample Street', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 865000, 'price_text' => '$840,000 to $890,000', 'beds' => 4, 'baths' => 2, 'cars' => 2, 'land_m2' => 1012,
        'category' => 'Duplex', 'headline' => 'Light & space near the river', 'authority' => 'exclusive',
    ]);
    expect($home->description)->toBe("A bright home.\nWith a north-facing yard & a new kitchen.")
        ->and($home->features)->toBe(['Air conditioning', 'Wine cellar', 'Bike store'])
        ->and($home->status)->toBe(Status::Active)
        ->and($home->visits->sole()->starts_at->toIso8601String())->toBe('2027-01-02T00:00:00+00:00')
        ->and(Media::query()->orderBy('position')->pluck('source')->map(fn (string $url): string => basename($url))->all())->toBe(['m.jpg', 'a.jpg', 'b.jpg', 'plan.jpg']);
});

it('counts the garage as a car space, and keeps the land apart from the house', function (): void {
    ($this->connect)('SAMPLE1');
    // A home with one garage and no other place for a car. The old website showed 0 cars, and the size of the house as the land.
    send(change('2026-12-29-08:00:00', '<address display="yes"><streetNumber>21</streetNumber><street>Sample Road</street><suburb>Geelong</suburb><state>VIC</state><postcode>3220</postcode></address><category name="House"/><landDetails><area unit="squareMeter">290</area></landDetails><buildingDetails><area unit="squareMeter">130</area></buildingDetails><features><bedrooms>3</bedrooms><bathrooms>2</bathrooms><garages>1</garages><carports>0</carports><openSpaces>0</openSpaces></features>'));

    expect(Listing::query()->sole()->only(['cars', 'land_m2', 'building_m2']))->toBe(['cars' => 1, 'land_m2' => 290, 'building_m2' => 130]);
});

it('reads rentals, land, farms and commercial, and asks about a type it does not know', function (): void {
    ($this->connect)('SAMPLE1');
    ($this->connect)('SAMPLE2');
    send(sample('mixed'));
    $by = Listing::query()->get()->keyBy('external_id');

    expect($by['L200']->only(['is_rental', 'rent_week', 'show_address', 'state']))->toBe(['is_rental' => true, 'rent_week' => 600, 'show_address' => false, 'state' => 'VIC'])
        ->and($by['P300']->status)->toBe(Status::UnderOffer)->and($by['P300']->category)->toBe('Residential land')
        ->and($by['F400']->land_m2)->toBe(800000)->and($by['F400']->category)->toBe('Mixed farming')->and($by['F400']->agency_id)->not->toBe($by['L200']->agency_id)
        ->and($by['C500']->only(['is_rental', 'rent_week', 'category']))->toBe(['is_rental' => true, 'rent_week' => 1000, 'category' => 'Other'])
        ->and($by['C500']->notes[0])->toContain('Moon Base');
});

it('makes no difference when the same file comes twice', function (): void {
    ($this->connect)('SAMPLE1');
    send(sample('residential'));
    $before = [Listing::query()->sole()->updated_at, DB::table('listing_events')->count(), Media::query()->count()];
    $this->travel(1)->minutes();
    send(sample('residential'));

    expect([Listing::query()->sole()->updated_at, DB::table('listing_events')->count(), Media::query()->count()])->toEqual($before);
    expect(Item::query()->orderBy('id')->pluck('status')->all())->toBe(['new', 'same']);
});

it('never lets an older file replace a newer one, whatever the file name', function (): void {
    ($this->connect)('SAMPLE1');
    send(sample('residential'));
    send(change('2026-12-22-09:00:00', '<headline>Newest words</headline>'));
    send(change('2026-12-21-09:00:00', '<headline>Older words</headline>'));

    expect(Listing::query()->sole()->headline)->toBe('Newest words');
    expect(Item::query()->orderBy('id')->pluck('status')->all())->toBe(['new', 'changed', 'older']);
});

it('keeps everything when a short update only says sold', function (): void {
    ($this->connect)('SAMPLE1');
    send(sample('residential'));
    send(change('2026-12-23', '<soldDetails><price display="no">880000</price><date>2026-12-23</date></soldDetails>', 'sold'));
    $home = Listing::query()->sole();

    expect($home->status)->toBe(Status::Sold)->and($home->sold_price)->toBe(880000)->and($home->show_sold_price)->toBeFalse()
        ->and($home->beds)->toBe(4)->and($home->headline)->toBe('Light & space near the river')->and(Media::query()->count())->toBe(4);
});

it('never touches the SRE package and bonus', function (): void {
    ($this->connect)('SAMPLE1');
    send(sample('residential'));
    Listing::query()->sole()->update(['package' => 'premium', 'bonus' => 2000]);
    send(change('2026-12-23', '<headline>Changed</headline><package>free</package><bonus>1</bonus>'));

    expect(Listing::query()->sole()->only(['package', 'bonus', 'headline']))->toBe(['package' => 'premium', 'bonus' => 2000, 'headline' => 'Changed']);
});

it('keeps an Early Access home early when the CRM says current', function (): void {
    ($this->connect)('SAMPLE1');
    send(sample('residential'));
    Listing::query()->sole()->update(['status' => 'early_access']);
    send(change('2026-12-23', '<headline>Changed</headline>'));
    expect(Listing::query()->sole()->status)->toBe(Status::EarlyAccess);
    send(change('2026-12-24', '', 'withdrawn'));
    expect(Listing::query()->sole()->status)->toBe(Status::Withdrawn);
});

it('changes photos and their order without fetching the ones it has', function (): void {
    ($this->connect)('SAMPLE1');
    send(sample('residential'));
    $kept = Media::query()->where('source', 'like', '%a.jpg')->value('id');
    send(change('2026-12-23', '<images><img id="m" modTime="2026-12-20" url="https://93.184.216.34/a.jpg"/><img id="a" modTime="2026-12-23" url="https://93.184.216.34/new.jpg"/></images>'));

    expect(Media::query()->orderBy('position')->pluck('id')->first())->toBe($kept)->and(Media::query()->count())->toBe(2);
});

it('waits for an agency that is not set up yet', function (): void {
    send(sample('residential'));
    expect(Item::query()->sole()->status)->toBe('nobody')->and(Listing::query()->count())->toBe(0);

    $owner = User::factory()->create();
    $agency = Agency::query()->create(['name' => 'Late Realty', 'owner_id' => $owner->id]);
    app(People::class)->add($owner, Role::Agency, $agency, 'active');
    $this->actingAs(staff())->post('/admin/feeds', ['agency_id' => $agency->id, 'crm' => 'eagle', 'code' => 'SAMPLE1'])->assertSessionHas('feed_link');
    expect(Listing::query()->sole()->agency_id)->toBe($agency->id);
});

it('keeps a broken file, says why, and carries on', function (string $body, string $why): void {
    ($this->connect)('SAMPLE1');
    send($body);
    expect(Message::query()->sole()->error)->toContain($why);
    send(sample('residential'));
    expect(Listing::query()->count())->toBe(1);
})->with([['<propertyList><residential>', 'not valid XML'], ['<propertyList/>', 'No listings'], ['<propertyList><residential><agentID>X</agentID></residential></propertyList>', 'uniqueID']]);

it('does not open files or expand tricks inside a feed', function (): void {
    $bomb = '<!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/passwd"><!ENTITY y "yyyyyyyyyy">]>'.change('2026-12-20', '<headline>&x;&y;</headline><description>d</description>');
    expect(fn () => app(ReaXml::class)->read($bomb))->toThrow(RuntimeException::class);
});

it('reads old Windows letters', function (): void {
    $xml = mb_convert_encoding('<?xml version="1.0" encoding="iso-8859-1"?>'.change('2026-12-20', '<headline>Café “corner”</headline>'), 'Windows-1252', 'UTF-8');
    expect(app(ReaXml::class)->read($xml)[0]['payload']['fields']['headline'])->toBe('Café “corner”');
});

it('takes a file from the private link of that agency only', function (): void {
    ($this->connect)('SAMPLE1');
    ($this->connect)('SAMPLE2');
    $link = '/feeds/'.str_pad('SAMPLE1', 48, 'x');
    $this->call('POST', $link, content: sample('mixed'))->assertAccepted();
    expect(Listing::query()->pluck('external_id')->sort()->values()->all())->toBe(['C500', 'L200', 'P300']);
    $this->call('POST', '/feeds/'.str_repeat('z', 48), content: 'x')->assertNotFound();
});

it('lets one listing fail without stopping the next', function (): void {
    $connection = ($this->connect)('SAMPLE1');
    Queue::fake();
    $real = app(ListingIntake::class);
    $this->mock(ListingIntake::class)->shouldReceive('receive')->andReturnUsing(fn ($incoming) => $incoming->externalId === 'P300' ? throw new RuntimeException('Broken on purpose') : $real->receive($incoming));
    $message = Message::query()->create(['way' => 'by-hand', 'path' => 'x', 'size' => 1]);
    foreach (app(ReaXml::class)->read(sample('mixed')) as $one) {
        Item::query()->create([...$one, 'message_id' => $message->id, 'connection_id' => $connection->id, 'status' => 'waiting']);
    }

    foreach (range(1, 3) as $ignored) {
        app()->call([new RunLane($connection->id), 'handle']);
    }

    expect(Item::query()->where('external_id', 'P300')->sole()->status)->toBe('failed')->and(Listing::query()->count())->toBe(3);
    $this->actingAs(staff())->get('/admin/feeds')->assertOk();
});

it('collects files left by FTP, and leaves one still being written', function (): void {
    ($this->connect)('SAMPLE1');
    $folder = sys_get_temp_dir().'/feeds-'.bin2hex(random_bytes(4));
    mkdir("{$folder}/eagle", recursive: true);
    config(['feeds.folder' => $folder]);
    file_put_contents("{$folder}/eagle/one.xml", sample('residential'));
    touch("{$folder}/eagle/one.xml", time() - 60);
    file_put_contents("{$folder}/eagle/two.xml", '<propertyList>');

    $this->artisan('feeds:collect')->assertSuccessful();
    expect(Listing::query()->count())->toBe(1)->and(file_exists("{$folder}/eagle/one.xml"))->toBeFalse()->and(file_exists("{$folder}/eagle/two.xml"))->toBeTrue();
});

it('reads homes from a hostile file, and never what the file points to', function (string $before, string $headline, string $encoding = 'UTF-8'): void {
    file_put_contents($secret = tempnam(sys_get_temp_dir(), 'sre'), 'TOPSECRET');
    $xml = '<?xml version="1.0" encoding="'.$encoding.'"?>'.str_replace('SECRET', $secret, $before).'<propertyList><residential modTime="2026-12-26-10:00:00" status="current"><agentID>SREAAAAA</agentID><uniqueID>X1</uniqueID><headline>'.str_replace('SECRET', $secret, $headline).'</headline><address><suburb>Lara</suburb></address><videoLink href="javascript:alert(1)"/></residential></propertyList>';

    try {
        $said = (string) json_encode(app(ReaXml::class)->read($xml));
    } catch (RuntimeException) {
        $said = '';
    }

    unlink($secret);
    expect($said)->not->toContain('TOPSECRET')->not->toContain('javascript:')->and(strlen($said))->toBeLessThan(5000);
})->with([
    'a file of the server' => ['<!DOCTYPE l [<!ENTITY x SYSTEM "file://SECRET">]>', '&x;'],
    'the same behind a comment' => ['<!DOCTYPE l [<!-- ]> --><!ENTITY x SYSTEM "file://SECRET">]>', '&x;'],
    'the same in other letters' => ['+ADwAIQ-DOCTYPE l [+ADwAIQ-ENTITY x SYSTEM "file://SECRET">]>', '&x;', 'UTF-7'],
    'words that grow in other letters' => ['+ADwAIQ-DOCTYPE l [+ADwAIQ-ENTITY a "'.str_repeat('ha', 500).'">+ADwAIQ-ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;&a;&a;">]>', '&b;', 'UTF-7'],
    'a file that wants another one in it' => ['', '<xi:include xmlns:xi="http://www.w3.org/2001/XInclude" href="file://SECRET" parse="text"/>'],
]);
