<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\People\Contracts\Faces;
use App\Modules\People\Contracts\Memberships;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Mail::fake();

    foreach (['module.network', 'module.sharing', 'sharing.invites', 'sharing.earn', 'inbox.on', 'site.public'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }

    $this->person = function (string $name, ?User $by = null, Role $role = Role::Buyer, int $days = 5): User {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['introduced_by' => $by?->id, 'created_at' => now()->subDays($days), 'last_seen_at' => now()->subDays(1)])->save();
        app(Memberships::class)->join($user, $role);

        return $user;
    };
    $this->ana = ($this->person)('Ana Bell', null, Role::Socialiser);
    $this->ben = ($this->person)('Ben Stone', $this->ana, Role::Seller);
    $this->cat = ($this->person)('Cat Moss', $this->ana, Role::Buyer, 200);
    $this->dan = ($this->person)('Dan Frost', $this->ben, Role::Socialiser);
    $this->eve = ($this->person)('Eve North', $this->dan);
    $this->other = ($this->person)('Otto West');
});

it('shows who joined, with a first name and one letter, by time and role', function (): void {
    $page = $this->actingAs($this->ana)->get('/network')->assertOk();
    expect(array_column($page->inertiaProps('people'), 'name'))->toBe(['Ben S.'])->and($page->inertiaProps('all'))->toBe(2)->and($page->inertiaProps('further'))->toBe(2)->and($page->content())->not->toContain('Stone')->not->toContain($this->ben->email);
    expect(array_column($this->get('/network?period=all')->inertiaProps('people'), 'label', 'name'))->toBe(['Ben S.' => 'Seller', 'Cat M.' => 'Member'])
        ->and(array_column($this->get('/network?period=all&role=seller')->inertiaProps('people'), 'name'))->toBe(['Ben S.'])
        ->and(array_column($this->get('/network?period=all&search=ca')->inertiaProps('people'), 'name'))->toBe(['Cat M.'])
        // Someone who looks for a last name learns nothing.
        ->and($this->get('/network?period=all&search=moss')->inertiaProps('people'))->toBe([])->and($this->get('/network?period=no&role=no&page=99')->assertOk()->inertiaProps('period'))->toBe('90');
    expect($this->get('/network/table?period=all')->assertOk()->streamedContent())->toContain('Ben S.')->not->toContain('Stone');
});

it('opens the tree only for people under the member', function (): void {
    $page = $this->actingAs($this->ana)->get('/network/tree')->assertOk();
    expect($page->inertiaProps('levels'))->toBe([2, 1, 1, 0, 0])->and(array_column($page->inertiaProps('first.people'), 'brought', 'name'))->toBe(['Cat M.' => 0, 'Ben S.' => 1]);
    $under = $this->getJson("/network/tree/{$this->ben->id}")->assertOk();
    expect($under->json('people.0.name'))->toBe('Dan F.')->and($under->json('people.0.level'))->toBe(2);
    $this->getJson("/network/tree/{$this->other->id}")->assertNotFound();
    // Nobody looks up: Ben does not see who Ana brought.
    $this->actingAs($this->ben)->getJson("/network/tree/{$this->ana->id}")->assertNotFound();
    $this->getJson("/network/tree/{$this->cat->id}")->assertNotFound();
});

it('stops at five levels', function (): void {
    $last = $this->eve;

    foreach (['F One', 'G Two', 'H Three'] as $name) {
        $last = ($this->person)($name, $last);
    }

    expect($this->actingAs($this->ana)->get('/network/tree')->inertiaProps('levels'))->toBe([2, 1, 1, 1, 1]);
    $this->getJson('/network/tree/'.$last->introduced_by)->assertNotFound();
});

it('lets a member write once to someone they brought, until there is an answer', function (): void {
    $send = fn (User $from, User $to, string $words = 'Hello and welcome') => $this->actingAs($from)->post("/network/{$to->id}/message", ['words' => $words]);
    $send($this->ana, $this->ben)->assertRedirect();
    $thread = app(Conversations::class)->with($this->ana->id, [$this->ben->id])[$this->ben->id];
    // A second first message opens the same conversation and adds nothing.
    $send($this->ana, $this->ben, 'Hello again')->assertRedirect("/messages/{$thread}");
    expect(DB::table('thread_messages')->where('thread_id', $thread)->count())->toBe(1);
    $write = fn (User $who) => $this->actingAs($who)->postJson("/messages/{$thread}", ['words' => 'And one more', 'key' => 'key-'.fake()->unique()->numerify('########')]);
    $write($this->ana)->assertUnprocessable();
    $write($this->ben)->assertOk();
    $write($this->ana)->assertOk();
    expect($this->actingAs($this->ben)->get("/messages/{$thread}")->inertiaProps('ai'))->toBeNull();
    // Not to the people of somebody else, not to a stranger; but to the person who invited you, yes.
    $send($this->ana, $this->dan)->assertNotFound();
    $send($this->ana, $this->other)->assertNotFound();
    $send($this->dan, $this->ben)->assertRedirect();
});

it('sends nothing to someone who blocked the member', function (): void {
    DB::table('thread_blocks')->insert(['user_id' => $this->ben->id, 'blocked_id' => $this->ana->id, 'created_at' => now()]);
    $this->actingAs($this->ana)->post("/network/{$this->ben->id}/message", ['words' => 'Hello there'])->assertSessionHasErrors('words');
    expect(DB::table('threads')->count())->toBe(0);
});

it('tells a visitor who invited them, before they join', function (): void {
    $this->withCookie('sre_introducer', $this->ana->share_code)->get('/join')->assertInertia(fn ($page) => $page->where('by', 'Ana B.'));
    app(Features::class)->change('module.network', Audience::Off, 'test');
    $this->withCookie('sre_introducer', $this->ana->share_code)->get('/join')->assertInertia(fn ($page) => $page->where('by', null));
    $this->actingAs($this->ana)->get('/network')->assertNotFound();
});

it('shows the photo of everyone in the tree who has one', function (): void {
    Storage::fake('public');
    $picture = UploadedFile::fake()->image('ben.jpg', 400, 400);
    app(Faces::class)->keep($this->ben->id, (string) $picture->getContent());
    $this->actingAs($this->ana)->get('/network/tree')->assertOk()->assertInertia(function ($page): void {
        $people = collect($page->toArray()['props']['first']['people'])->pluck('photo', 'name');
        expect($people['Ben S.'])->toContain('-s.webp')->and($people['Cat M.'])->toBeNull();
    });
});

it('shows SRE who stands above and under a member, and shows it to nobody else', function (): void {
    [$top, $mid, $low] = [User::factory()->create(['name' => 'Tina Top']), User::factory()->create(['name' => 'Mick Middle']), User::factory()->create(['name' => 'Lola Low'])];
    $mid->forceFill(['introduced_by' => $top->id])->save();
    $low->forceFill(['introduced_by' => $mid->id])->save();
    $this->actingAs($top)->get('/admin/network')->assertNotFound();
    // A member reads who brought them, and nobody above that.
    app(Features::class)->change('module.network', Audience::Everyone, 'test');
    $this->actingAs($low)->get('/network/tree')->assertInertia(fn ($page) => $page->where('by.name', 'Mick M.'))->assertDontSee('Tina');
    $staff = User::factory()->create(['is_staff' => true]);
    $staff->forceFill(['last_role' => (string) app(People::class)->add($staff, Role::Admin, null, 'active')->id])->save();
    $this->actingAs($staff)->get('/admin/network')->assertOk()->assertInertia(fn ($page) => $page->has('most')->where('person', null));
    $this->get('/admin/network?search=middle')->assertInertia(fn ($page) => $page->has('found', 1)->where('found.0.name', 'Mick Middle'));
    $this->get("/admin/network?person={$low->id}")->assertInertia(fn ($page) => $page->where('above.0.name', 'Mick Middle')->where('above.1.name', 'Tina Top'));
    $this->getJson("/admin/network/{$top->id}")->assertJsonPath('people.0.name', 'Mick Middle');
});
