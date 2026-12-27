<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Feeds\Box;
use App\Modules\Feeds\Connection;
use App\Modules\Feeds\Item;
use App\Modules\Listings\Listing;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    Mail::fake();
    app(Features::class)->change('feeds.self-service', Audience::Everyone, 'test');
    $this->owner = User::factory()->create(['email' => 'olivia@bay.test']);
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    $this->owner->forceFill(['last_role' => (string) app(People::class)->add($this->owner, Role::Agency, $this->agency, 'active')->id])->save();
    $this->link = Connection::query()->create(['agency_id' => $this->agency->id, 'crm' => 'other', 'code' => 'BAY001', 'is_on' => true]);
    $address = $this->link->newLink();
    $this->path = (string) parse_url($address, PHP_URL_PATH);
    $this->clock = 0;
    $this->send = function (array $homes): void {
        $this->clock++;
        $time = '2026-12-20-10:'.str_pad((string) $this->clock, 2, '0', STR_PAD_LEFT).':00';
        $xml = implode('', array_map(fn (int $id, array $one): string => "<residential modTime=\"{$time}\" status=\"{$one[0]}\"><agentID>BAY001</agentID><uniqueID>{$id}</uniqueID><category name=\"House\"/><price>{$one[1]}</price><address><streetNumber>{$id}</streetNumber><street>Bay Road</street><suburb>Geelong</suburb><state>VIC</state><postcode>3220</postcode></address><headline>A home</headline></residential>", array_keys($homes), $homes));
        $this->call('POST', $this->path, server: ['CONTENT_TYPE' => 'application/xml'], content: "<propertyList>{$xml}</propertyList>")->assertSuccessful();
    };
    ($this->send)(array_fill_keys(range(1, 12), ['current', 600000]));
    Listing::query()->update(['status' => 'active', 'published_at' => now()]);
    $this->live = fn (): int => Listing::query()->where('status', 'active')->count();
});

it('lets a few homes go, as on any day', function (): void {
    ($this->send)([1 => ['withdrawn', 600000], 2 => ['withdrawn', 600000]]);
    expect(($this->live)())->toBe(10)->and($this->link->refresh()->held_at)->toBeNull();
    Mail::assertNothingQueued();
});

it('holds many at once, and asks the agency', function (): void {
    ($this->send)(array_fill_keys(range(1, 9), ['withdrawn', 600000]));
    expect(($this->live)())->toBe(12)->and($this->link->refresh()->held_at)->not->toBeNull();
    expect(Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('olivia@bay.test'))->sole()->letter->subject)->toBe('Your CRM wants to change many homes at once');
    $this->actingAs($this->owner)->get('/crm')->assertInertia(fn ($page) => $page->has('connections.0.held', 9)->where('connections.0.held.0.what', 'Off the market'));
    $this->post("/crm/{$this->link->id}/held", ['right' => false])->assertSessionHas('message');
    expect(($this->live)())->toBe(12)->and(Item::query()->where('status', 'refused')->count())->toBe(9);
    // A normal change goes on, and is not held for what was refused.
    ($this->send)([10 => ['current', 590000]]);
    expect((int) Listing::query()->where('price', 590000)->count())->toBe(1);
});

it('goes on after a yes', function (): void {
    ($this->send)(array_fill_keys(range(1, 9), ['withdrawn', 600000]));
    $this->actingAs($this->owner)->post("/crm/{$this->link->id}/held", ['right' => true])->assertSessionHas('message', 'Thank you. The changes go on now.');
    expect(($this->live)())->toBe(3)->and($this->link->refresh()->held_at)->toBeNull();
    ($this->send)([10 => ['withdrawn', 600000]]);
    expect(($this->live)())->toBe(2);
});

it('sees it also when each home comes in a file of its own', function (): void {
    foreach (range(1, 9) as $id) {
        ($this->send)([$id => ['withdrawn', 600000]]);
    }

    // The first four look like a normal day. The fifth does not.
    expect(($this->live)())->toBe(8)->and(Item::query()->where('status', 'held')->count())->toBe(5);
    Mail::assertQueuedCount(1);
});

it('holds prices that fall by more than half', function (): void {
    ($this->send)(array_fill_keys(range(1, 6), ['current', 1000]));
    expect(Listing::query()->where('price', 1000)->count())->toBe(0);
    $this->actingAs($this->owner)->get('/crm')->assertInertia(fn ($page) => $page->where('connections.0.held.0.what', 'New price $1,000'));
});

it('lets only the agency itself decide', function (): void {
    ($this->send)(array_fill_keys(range(1, 9), ['withdrawn', 600000]));
    $other = User::factory()->create();
    $other->forceFill(['last_role' => (string) app(People::class)->add($other, Role::Agency, Agency::query()->create(['name' => 'Other', 'owner_id' => $other->id]), 'active')->id])->save();
    $this->actingAs($other)->postJson("/crm/{$this->link->id}/held", ['right' => true])->assertNotFound();
    expect(($this->live)())->toBe(12);
});

it('tells the agency when the FTP login is used from a new place', function (): void {
    config(['feeds.door_key' => $key = str_repeat('k', 40)]);
    $password = app(Box::class)->open($this->link);
    $come = fn (string $ip) => $this->postJson("/feeds-door?key={$key}", ['username' => 'bay001', 'password' => $password, 'protocol' => 'FTP', 'ip' => $ip])->assertOk();
    $come('203.0.113.7');
    $come('203.0.113.200');
    Mail::assertNothingQueued();
    $come('198.51.100.9');
    $come('192.0.2.9');
    expect(Mail::queued(LetterMail::class)->sole()->letter->subject)->toBe('Your FTP login was used from a new place')->and(DB::table('feed_places')->pluck('place')->all())->toBe(['203.0.113', '198.51.100', '192.0.2']);
});
