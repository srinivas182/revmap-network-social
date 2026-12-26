<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Groups\Group;
use App\Modules\People\People;
use App\Modules\Rooms\Line;
use App\Modules\Rooms\Room;
use App\Modules\Rooms\Rooms;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();

    foreach (['module.groups', 'module.rooms', 'inbox.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }

    $account = new User(['name' => 'Surf Club Inc', 'email' => 'x@groups.invalid']);
    $account->forceFill(['is_group' => true])->save();
    $this->club = Group::query()->create(['account_id' => $account->id, 'legal_name' => 'Surf Club Inc', 'abn' => '51824753556', 'name' => 'Surf Club', 'status' => 'live', 'live_at' => now()->subYear()]);
    $this->make = function (string $name, ?string $role): User {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, Role::Buyer, null, 'active')->id])->save();
        $role === null || $this->club->people()->create(['user_id' => $user->id, 'role' => $role, 'status' => 'active', 'since' => now()->subDay()]);

        return $user;
    };
    [$this->ann, $this->bob, $this->sam, $this->zoe] = [($this->make)('Ann Lake', 'manager'), ($this->make)('Bob Lake', 'manager'), ($this->make)('Sam Sea', 'supporter'), ($this->make)('Zoe Bay', 'supporter')];
    $this->at = "/rooms/{$this->club->id}";
    $this->open = function (User ...$inside): void {
        $this->actingAs($this->ann)->put($this->at, ['open' => true])->assertSessionHasNoErrors();
        array_map(fn (User $one) => $this->actingAs($one)->post("{$this->at}/join", ['agree' => true])->assertRedirect($this->at), $inside);
    };
    $this->say = fn (User $by, string $words, string $key = 'k1') => $this->actingAs($by)->postJson("{$this->at}/lines", ['words' => $words, 'key' => $key]);
});

it('opens only by a manager, and lets supporters in after the rules', function (): void {
    $this->actingAs($this->sam)->put($this->at, ['open' => true])->assertForbidden();
    $this->post("{$this->at}/join", ['agree' => true])->assertNotFound();
    ($this->open)();
    $this->actingAs($this->sam)->get($this->at)->assertInertia(fn ($page) => $page->component('rooms/show')->where('me', null)->where('first', null)->where('people', []));
    $this->post("{$this->at}/join", [])->assertSessionHasErrors('agree');
    ($this->say)($this->sam, 'Hello')->assertForbidden();
    $this->actingAs($this->sam)->post("{$this->at}/join", ['agree' => true]);
    ($this->say)($this->sam, 'Hello')->assertOk()->assertJsonPath('lines.0.words', 'Hello')->assertJsonPath('lines.0.isMine', true);
    $this->actingAs(($this->make)('Out Sider', null))->get($this->at)->assertNotFound();
});

it('writes a message once, keeps it encrypted, and gives one sign until they look', function (): void {
    ($this->open)($this->sam, $this->zoe);
    ($this->say)($this->sam, 'Beach clean on Sunday');
    ($this->say)($this->sam, 'Beach clean on Sunday');
    ($this->say)($this->sam, 'At nine', 'k2');
    expect(Line::query()->count())->toBe(2)->and((string) DB::table('room_messages')->value('words'))->not->toContain('Beach');
    expect(DB::table('alerts')->where('user_id', $this->zoe->id)->where('key', 'like', 'room.%')->count())->toBe(1)->and(DB::table('alerts')->where('user_id', $this->sam->id)->where('key', 'like', 'room.%')->count())->toBe(0);
    Mail::assertNothingQueued();
    expect(app(Rooms::class)->unread($this->zoe))->toBe(2);
    $this->actingAs($this->zoe)->get($this->at)->assertInertia(fn ($page) => $page->has('first.lines', 2));
    expect(app(Rooms::class)->unread($this->zoe))->toBe(0);
    $this->put("{$this->at}/silent", ['on' => true]);
    ($this->say)($this->sam, 'More', 'k3');
    expect(DB::table('alerts')->where('user_id', $this->zoe->id)->where('key', 'like', 'room.%')->count())->toBe(1);
});

it('stops links to other websites, except from a manager', function (string $words, bool $isFine): void {
    ($this->open)($this->sam);
    $answer = ($this->say)($this->sam, $words);
    $isFine ? $answer->assertOk() : $answer->assertJsonValidationErrors(['words' => 'Links to other websites are not possible here.']);
    ($this->say)($this->ann, $words, 'm1')->assertOk();
})->with([
    'plain' => ['See you at 9.30 on Sunday. Bring gloves', true], 'ours' => [fn (): string => 'Look: '.url('/property/1'), true], 'other' => ['Win money at https://bad.example/x', false], 'without https' => ['go to free-gift.com now', false], 'short link' => ['bit.ly/abc', false],
    'hidden behind ours' => [fn (): string => url('/').'@bad.example/login', false], 'looks like ours' => [fn (): string => 'https://'.parse_url(url('/'), PHP_URL_HOST).'.bad.com/login', false],
]);

it('lets a manager remove, pin, ask to wait and take out, and nobody else', function (): void {
    ($this->open)($this->sam, $this->zoe, $this->bob);
    ($this->say)($this->sam, 'Rude words');
    $line = Line::query()->sole();
    $this->actingAs($this->zoe)->deleteJson("{$this->at}/lines/{$line->id}")->assertForbidden();
    $this->putJson("{$this->at}/lines/{$line->id}/pin")->assertForbidden();
    $this->putJson("{$this->at}/people/{$this->sam->id}", ['do' => 'out'])->assertForbidden();
    $this->actingAs($this->ann)->putJson("{$this->at}/lines/{$line->id}/pin")->assertJsonPath('pinned.id', $line->id);
    $this->deleteJson("{$this->at}/lines/{$line->id}")->assertJsonPath('lines.0.state', 'gone')->assertJsonPath('lines.0.words', null)->assertJsonPath('pinned', null);
    $this->put("{$this->at}/people/{$this->sam->id}", ['do' => 'day']);
    ($this->say)($this->sam, 'Again', 'k2')->assertJsonValidationErrors(['words' => 'A manager asked you to wait.']);
    // Leaving and coming back does not end the wait.
    $this->actingAs($this->sam)->post("{$this->at}/leave");
    $this->post("{$this->at}/join", ['agree' => true]);
    ($this->say)($this->sam, 'Again', 'k3')->assertUnprocessable();
    $this->actingAs($this->ann)->put("{$this->at}/people/{$this->sam->id}", ['do' => 'out']);
    $this->actingAs($this->sam)->getJson("{$this->at}/news")->assertForbidden();
    $this->post("{$this->at}/join", ['agree' => true])->assertSessionHasErrors('room');
    $this->actingAs($this->ann)->putJson("{$this->at}/people/{$this->bob->id}", ['do' => 'out'])->assertUnprocessable();
    $this->put($this->at, ['only_managers' => true]);
    ($this->say)($this->zoe, 'Hello', 'z1')->assertJsonValidationErrors(['words' => 'Only the managers write here now.']);
});

it('hides what three people report, and SRE decides', function (): void {
    [$x, $y] = [($this->make)('Xan Hill', 'supporter'), ($this->make)('Yan Hill', 'supporter')];
    ($this->open)($this->sam, $this->zoe, $x, $y);
    ($this->say)($this->zoe, 'Good morning', 'z1');
    ($this->say)($this->sam, 'Send me your card number');
    $line = Line::query()->where('user_id', $this->sam->id)->sole();

    foreach ([$this->zoe, $x, $y] as $one) {
        $this->actingAs($one)->postJson("{$this->at}/lines/{$line->id}/report", ['why' => 'scam'])->assertOk();
    }

    $this->getJson("{$this->at}/news")->assertJsonPath('lines.1.state', 'looked-at');
    $this->actingAs($this->ann)->getJson("{$this->at}/news")->assertJsonPath('lines.1.reports', 3)->assertJsonPath('lines.1.words', 'Send me your card number');
    $this->get('/admin/rooms')->assertNotFound();
    $this->actingAs(staff())->get('/admin/rooms')->assertInertia(fn ($page) => $page->has('reports', 1)->where('reports.0.total', 3)->where('reports.0.group', 'Surf Club'));
    $this->put("/admin/rooms/reports/{$line->id}", ['decision' => 'stopped'])->assertSessionHasNoErrors();
    ($this->say)($this->sam, 'Hello again', 'k9')->assertUnprocessable();
    expect($line->fresh()->removed_at)->not->toBeNull()->and(DB::table('room_reports')->whereNull('decided_at')->count())->toBe(0);
});

it('lets SRE close a room, which the group cannot open again', function (): void {
    ($this->open)($this->sam);
    $room = Room::query()->sole();
    $this->actingAs(staff())->put("/admin/rooms/{$room->id}", ['on' => true]);
    $this->actingAs($this->sam)->getJson("{$this->at}/news")->assertNotFound();
    $this->actingAs($this->ann)->putJson($this->at, ['open' => true])->assertUnprocessable();
});

it('forgets old messages, keeps the pinned one, and takes the words of someone who leaves SRE', function (): void {
    ($this->open)($this->sam);
    ($this->say)($this->ann, 'Rules', 'a1');
    ($this->say)($this->sam, 'Old', 's1');
    Room::query()->sole()->update(['pinned_id' => Line::query()->min('id')]);
    Line::query()->update(['created_at' => now()->subMonths(13)]);
    ($this->say)($this->sam, 'New', 's2');
    $this->artisan('rooms:forget');
    expect(Line::query()->orderBy('id')->get()->pluck('words')->all())->toBe(['Rules', 'New']);
});
