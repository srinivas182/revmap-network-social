<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Campaigns\Catalogue;
use App\Modules\Campaigns\Friend;
use App\Modules\Campaigns\Sender;
use App\Modules\Contacts\Contact;
use App\Modules\Groups\Group;
use App\Modules\Leads\Board;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->at = fn (string $time) => $this->travelTo(CarbonImmutable::parse($time, 'Australia/Melbourne'));
    ($this->at)('2027-06-02 10:05');
    Mail::fake();

    foreach (['module.contacts', 'module.campaigns', 'module.groups', 'module.network', 'leads.on', 'sharing.on'] as $one) {
        rescue(fn () => app(Features::class)->change($one, Audience::Everyone, 'test'), report: false);
    }

    app(Settings::class)->set('campaigns.advice', 'Our lawyer, 1 June 2027', 'test');
    $this->make = function (string $name, Role $role, ?Agency $agency = null): User {
        $user = User::factory()->create(['name' => $name, 'email' => Str::slug($name, '.').'@members.test', 'created_at' => now()->subYears(2)]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, 'active')->id])->save();

        return $user;
    };
    $this->news = fn (User $user, bool $yes = true) => DB::table('alert_choices')->upsert([['user_id' => $user->id, 'email' => json_encode(['news' => $yes]), 'text' => '{}', 'push' => '{}', 'quiet_from' => '21:00', 'quiet_to' => '07:00', 'quiet_emails' => false, 'zone' => 'Australia/Melbourne', 'created_at' => now(), 'updated_at' => now()]], ['user_id'], ['email']);
    $this->on = fn (User $user, string ...$keys) => $this->actingAs($user)->put('/campaigns/switch', ['campaigns' => $keys, 'on' => true])->assertSessionHasNoErrors();
    $this->mails = fn (string $to): array => Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($to))->map(fn (LetterMail $mail): string => $mail->letter->subject)->values()->all();
    $this->go = fn () => $this->artisan('campaigns:send')->assertSuccessful();
});

it('has every campaign of every role in the list, with a part that knows its day', function (): void {
    $all = Catalogue::all();

    foreach (Role::cases() as $role) {
        foreach (Catalogue::for($role) as $group => $keys) {
            expect(Catalogue::GROUPS)->toHaveKey($group);
            array_map(fn (string $key) => expect($all)->toHaveKey($key)->and(app(Sender::class)->source($key))->not->toBeNull($key), $keys);
        }
    }
});

it('writes to renters and landlords about their lease', function (): void {
    $boss = User::factory()->create();
    $agency = Agency::query()->create(['name' => 'Coast Rentals', 'owner_id' => $boss->id, 'abn' => '51824753556']);
    $rita = ($this->make)('Rita Moss', Role::PropertyManager, $agency);
    $person = fn (string $name, string $tag, array $with): Contact => Contact::query()->create(['agency_id' => $agency->id, 'agent_id' => $rita->id, 'name' => $name, 'email' => Str::lower($name).'@example.test', 'tags' => [$tag], 'agree' => 'client', ...$with]);
    $person('New', 'Renter', ['lease_from' => '2027-06-01']);
    $person('Soon', 'Renter', ['lease_until' => '2027-08-31']);
    $person('Owner', 'Landlord', ['lease_until' => '2027-09-30']);
    $person('Buyer', 'Buyer', ['lease_until' => '2027-08-31']);
    $this->actingAs($rita)->get('/campaigns')->assertInertia(fn ($page) => $page->has('groups', 3)->where('groups.0.key', 'renters')->where('hasContacts', true));
    ($this->on)($rita, 'moved-in', 'lease-soon', 'landlord-lease');
    ($this->go)();
    expect(($this->mails)('new@example.test'))->toBe(['Welcome to your new home, New'])->and(($this->mails)('soon@example.test'))->toBe(['Your lease ends on 31 August 2027'])->and(($this->mails)('owner@example.test'))->toBe(['The lease of your home ends on 30 September 2027'])->and(($this->mails)('buyer@example.test'))->toBe([]);
});

it('thanks the customers of a local business', function (): void {
    $gus = ($this->make)('Gus Green', Role::Advertiser);
    $board = Board::ofPerson($gus->id, 'advert');
    $stages = Board::stages($board);
    $lead = fn (string $name, string $kind): Lead => Lead::query()->create(['board' => $board, 'stage_id' => $stages->firstWhere('kind', $kind)->id, 'kind' => 'advert', 'about' => 'A quote', 'agent_id' => $gus->id, 'name' => $name, 'email' => Str::lower($name).'@example.test', 'agreed' => 'x', 'moved_at' => now(), 'ended_at' => now()->subDay()]);
    $lead('Won', 'won');
    $lead('Lost', 'lost');
    ($this->on)($gus, 'job-thanks');
    ($this->go)();
    expect(($this->mails)('won@example.test'))->toBe(['Thank you, Won'])->and(($this->mails)('lost@example.test'))->toBe([]);
    expect(Mail::queued(LetterMail::class)->sole()->render())->toContain('Thank you for choosing Gus Green', 'Sent by Gus Green');
});

it('lets both managers of a group write to supporters who said yes', function (): void {
    [$ann, $bob] = [($this->make)('Ann Lake', Role::Community), ($this->make)('Bob Lake', Role::Community)];
    $account = new User(['name' => 'Surf Club Inc', 'email' => 'x@groups.invalid']);
    $account->forceFill(['is_group' => true])->save();
    $club = Group::query()->create(['account_id' => $account->id, 'legal_name' => 'Surf Club Inc', 'abn' => '51824753556', 'name' => 'Surf Club', 'status' => 'live', 'live_at' => now()->subYear()]);

    foreach ([$ann, $bob] as $one) {
        $club->people()->create(['user_id' => $one->id, 'role' => 'manager', 'status' => 'active', 'since' => now()->subYear()]);
    }

    foreach (['Yes Sup' => true, 'No Sup' => false] as $name => $yes) {
        $one = ($this->make)($name, Role::Buyer);
        ($this->news)($one, $yes);
        $club->people()->create(['user_id' => $one->id, 'role' => 'supporter', 'status' => 'active', 'since' => now()->subDay()]);
    }

    ($this->on)($ann, 'support-thanks');
    $this->actingAs($bob)->get('/campaigns')->assertInertia(fn ($page) => $page->where('groups.0.mails.0.on', true)->where('groups.0.mails.0.people', 1)->where('from.company', 'Surf Club'));
    ($this->go)();
    expect(($this->mails)('yes.sup@members.test'))->toBe(['Thank you for helping Surf Club'])->and(($this->mails)('no.sup@members.test'))->toBe([]);
    $mail = Mail::queued(LetterMail::class)->sole();
    expect($mail->letter->replyTo)->toBe('ann.lake@members.test')->and($mail->render())->toContain('ABN 51 824 753 556');
});

it('welcomes people who joined through a member, and shows them how to share', function (): void {
    $kai = ($this->make)('Kai Stone', Role::Socialiser);
    $join = function (string $name, string $at, ?User $by) {
        $user = ($this->make)($name, Role::Buyer);
        $user->forceFill(['introduced_by' => $by?->id, 'created_at' => CarbonImmutable::parse($at, 'Australia/Melbourne')])->save();
        ($this->news)($user);
    };
    $join('New One', '2027-06-01 12:00', $kai);
    $join('Week One', '2027-05-26 12:00', $kai);
    $join('Not Mine', '2027-06-01 12:00', null);
    ($this->on)($kai, 'joined', 'first-share');
    ($this->go)();
    expect(($this->mails)('new.one@members.test'))->toBe(['Good to have you here, New'])->and(($this->mails)('week.one@members.test'))->toBe(['Your first share, Week'])->and(($this->mails)('not.mine@members.test'))->toBe([]);
});

it('asks a friend of a seller once, and writes only after a yes', function (): void {
    $sue = ($this->make)('Sue Field', Role::Seller);
    $home = Listing::query()->create(['agent_id' => $sue->id, 'by_owner' => true, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000, 'published_at' => now()->subHours(3)]);
    ($this->on)($sue, 'sale-live', 'sale-sold');
    $this->actingAs($sue)->post('/campaigns/friends', ['name' => 'Rose Field', 'email' => 'Rose@example.test'])->assertSessionHasNoErrors();
    $this->post('/campaigns/friends', ['name' => 'Rose', 'email' => 'rose@example.test'])->assertSessionHasErrors(['email' => 'You asked this person already.']);
    $this->post('/campaigns/friends', ['name' => 'See www.bad.test', 'email' => 'b@example.test'])->assertSessionHasErrors('name');
    ($this->go)();
    expect(($this->mails)('rose@example.test'))->toBe(['Sue Field would like to tell you about the sale of a home']);
    expect((string) DB::table('campaign_friends')->value('email'))->not->toContain('rose');
    $token = Friend::query()->sole()->token;
    $this->app['auth']->forgetGuards();
    $this->get("/campaigns/friend/{$token}")->assertInertia(fn ($page) => $page->component('campaigns/friend')->where('from', 'Sue Field')->where('said', null));
    $this->post("/campaigns/friend/{$token}", ['yes' => true])->assertRedirect("/campaigns/friend/{$token}");
    ($this->go)();
    expect(($this->mails)('rose@example.test')[1])->toBe('Sue Field is selling a home');
    $home->update(['status' => 'sold', 'sold_on' => '2027-06-02']);
    $this->post("/campaigns/friend/{$token}", ['yes' => false]);
    ($this->go)();
    expect(($this->mails)('rose@example.test'))->toHaveCount(2);
});

it('does not ask someone again who said no to another member', function (): void {
    [$a, $b] = [($this->make)('Al One', Role::Seller), ($this->make)('Bo Two', Role::Buyer)];
    $this->actingAs($a)->post('/campaigns/friends', ['name' => 'Kim', 'email' => 'kim@example.test']);
    $this->post('/campaigns/friend/'.Friend::query()->sole()->token, ['yes' => false]);
    $this->actingAs($b)->post('/campaigns/friends', ['name' => 'Kim', 'email' => 'kim@example.test'])->assertSessionHasNoErrors();
    expect(($this->mails)('kim@example.test'))->toHaveCount(1);
});

it('tells the friends of a buyer about the move, and keeps the address closed', function (): void {
    $max = ($this->make)('Max Hill', Role::Buyer);
    $this->actingAs($max)->put('/campaigns/move', ['day' => '2027-06-09', 'address' => '9 Example Court, Torquay'])->assertSessionHasNoErrors();
    Friend::query()->create(['user_id' => $max->id, 'name' => 'Zoe Hall', 'email' => 'zoe@example.test', 'person' => Sender::person('zoe@example.test'), 'token' => Str::random(40), 'said_yes_at' => now()]);
    ($this->on)($max, 'move-soon', 'move-day');
    $this->get('/campaigns')->assertInertia(fn ($page) => $page->where('move.address', '9 Example Court, Torquay')->has('friends', 1)->where('hasContacts', false));
    expect((string) DB::table('campaign_moves')->value('address'))->not->toContain('Torquay');
    ($this->go)();
    ($this->at)('2027-06-09 10:05');
    ($this->go)();
    expect(($this->mails)('zoe@example.test'))->toBe(['Max Hill is moving', 'Max Hill has a new address'])->and(Mail::queued(LetterMail::class)->last()->render())->toContain('9 Example Court, Torquay');
});

it('lets HQ write to members who said yes, and a stop there ends all news', function (): void {
    $hq = staff();
    $eve = ($this->make)('Eve Park', Role::Buyer);
    $eve->forceFill(['created_at' => CarbonImmutable::parse('2027-05-30 12:00', 'Australia/Melbourne'), 'email_verified_at' => now()])->save();
    ($this->news)($eve);
    ($this->on)($hq, 'member-first');
    ($this->go)();
    expect(($this->mails)('eve.park@members.test'))->toBe(['Three good first steps, Eve']);
    $mail = Mail::queued(LetterMail::class)->sole();
    expect($mail->render())->toContain('Sent by Social Real Estate');
    $token = DB::table('campaign_sends')->value('token');
    $this->post("/campaigns/stop/{$token}", ['List-Unsubscribe' => 'One-Click'])->assertOk();
    expect(json_decode((string) DB::table('alert_choices')->where('user_id', $eve->id)->value('email'), true)['news'])->toBeFalse();
    $hq->forceFill(['staff_areas' => ['support']])->save();
    $this->actingAs($hq->fresh())->get('/campaigns')->assertNotFound();
});
