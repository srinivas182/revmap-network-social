<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\ClaudeWriter;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Assistant\Contracts\Writer;
use App\Modules\Assistant\Credits;
use App\Modules\Assistant\Purse;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Listings\Listing;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    app(Features::class)->change('assistant.tools', Audience::Everyone, 'test');
    $this->answers = ['Good words'];
    $this->mock(Writer::class, function ($writer): void {
        $writer->shouldReceive('isReady')->andReturnTrue();
        $writer->shouldReceive('write')->andReturnUsing(function (): ?array {
            $text = count($this->answers) > 1 ? array_shift($this->answers) : $this->answers[0];

            return $text === null ? null : ['text' => $text, 'in' => 10, 'out' => 20];
        });
    });
    $person = function (Role $role, ?Agency $agency = null): User {
        $user = User::factory()->create();
        $agency ??= Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $user->id]);
        $member = app(People::class)->add($user, $role, $agency, 'active');
        $user->forceFill(['last_role' => (string) $member->id])->save();

        return $user;
    };
    $this->owner = $person(Role::Agency);
    $this->agency = Agency::query()->sole();
    $this->agent = $person(Role::Agent, $this->agency);
    $this->ask = fn (?User $user = null, Task $task = Task::ListingImprove, string $facts = 'Beds: 3') => app(AiDesk::class)->ask($user ?? $this->agent, $this->agency->id, $task, 'rules', $facts, 50);
});

it('shares one purse in an agency, and counts every credit', function (): void {
    expect(($this->ask)()->left)->toBe(99)->and(($this->ask)($this->owner, Task::ListingDraft)->left)->toBe(97)->and(Purse::query()->count())->toBe(1);
    expect(app(Credits::class)->used(Purse::query()->sole(), $this->agent->id))->toBe(1);
});

it('uses free credits first, then extra, and stops at zero', function (): void {
    app(Settings::class)->set('assistant.free-agency', 1, 'test');
    $credits = app(Credits::class);
    $credits->add($credits->purse($this->owner, $this->agency->id), 2, 'gift', null);
    expect(($this->ask)($this->agent, Task::ListingDraft)->left)->toBe(1);
    expect(Purse::query()->sole()->only(['free', 'extra']))->toBe(['free' => 0, 'extra' => 1]);
    expect(($this->ask)($this->agent, Task::ListingDraft)->state)->toBe('empty')->and(($this->ask)()->state)->toBe('done')->and(($this->ask)()->state)->toBe('empty');
});

it('takes no credit when the AI fails or makes up a number', function (): void {
    $this->answers = [null, 'Close to 5 schools', 'Has 3 beds'];
    expect(($this->ask)()->state)->toBe('failed')->and(($this->ask)()->state)->toBe('failed')->and(Purse::query()->sole()->left())->toBe(100);
    expect(($this->ask)()->state)->toBe('done')->and(Purse::query()->sole()->left())->toBe(99);
});

it('gives back a credit after a crash', function (): void {
    ($this->ask)();
    DB::table('ai_uses')->update(['status' => 'running', 'created_at' => now()->subHour()]);
    $this->artisan('assistant:return-lost');
    $this->artisan('assistant:return-lost');
    expect(Purse::query()->sole()->left())->toBe(100);
});

it('fills the free credits each month and keeps the extra ones', function (): void {
    $this->travelTo('2026-12-15');
    ($this->ask)();
    $credits = app(Credits::class);
    $credits->add(Purse::query()->sole(), 7, 'gift', null);
    $this->travelTo('2027-01-02');
    expect($credits->purse($this->owner, $this->agency->id)->only(['free', 'extra']))->toBe(['free' => 100, 'extra' => 7]);
});

it('keeps each person inside the limit the owner sets', function (): void {
    $this->actingAs($this->owner)->put("/ai-credits/people/{$this->agent->id}", ['limit' => 1])->assertSessionHasNoErrors();
    expect(($this->ask)()->state)->toBe('done')->and(($this->ask)()->state)->toBe('limit')->and(($this->ask)($this->owner)->state)->toBe('done');
    $this->put('/ai-credits/people/'.User::factory()->create()->id, ['limit' => 1])->assertNotFound();
    $this->actingAs($this->agent)->put("/ai-credits/people/{$this->agent->id}", ['limit' => 900])->assertForbidden();
    $this->get('/ai-credits')->assertOk()->assertInertia(fn ($page) => $page->has('people', 0)->has('history', 1)->where('used', 1));
});

it('lets Admin add credits with a reason', function (): void {
    $this->actingAs($this->owner)->post('/ai-credits/more');
    $purse = Purse::query()->sole();
    $admin = staff();
    $this->actingAs($admin)->get('/admin/ai')->assertOk()->assertInertia(fn ($page) => $page->where('purses.0.asked', true));
    $this->withSession(['auth.confirmed_at' => time(), 'auth.password_confirmed_at' => time()])->post("/admin/ai/{$purse->id}", ['credits' => 50, 'reason' => 'Pilot agency']);
    expect($purse->refresh()->only(['extra', 'asked_at']))->toBe(['extra' => 50, 'asked_at' => null]);
});

it('improves what a person wrote, without losing it when AI fails', function (): void {
    $home = Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->agent->id, 'kind' => 'residential', 'category' => 'House', 'suburb' => 'Lara', 'beds' => 3]);
    $this->answers = ["A calm home\n\nThree bedrooms and a garden.", null];
    $body = ['how' => 'warmer', 'headline' => 'Home', 'description' => 'Three bedrooms and a garden here.'];
    $this->actingAs($this->agent)->postJson("/listings/{$home->id}/improve", $body)->assertJson(['headline' => 'A calm home', 'problem' => null, 'left' => 99]);
    $this->postJson("/listings/{$home->id}/improve", $body)->assertJson(['description' => null, 'left' => 99]);
    $this->postJson("/listings/{$home->id}/improve", ['how' => 'poem'] + $body)->assertUnprocessable();
    expect($home->refresh()->description)->toBeNull();
});

it('is hidden while its switch is off', function (): void {
    app(Features::class)->change('assistant.tools', Audience::Off, 'test');
    $this->actingAs($this->agent)->get('/ai-credits')->assertNotFound();
    expect(($this->ask)()->state)->toBe('off')->and(Purse::query()->count())->toBe(0);
});

it('sends the photos to the AI, and takes the credits of that button', function (): void {
    app()->forgetInstance(Writer::class);
    app()->bind(Writer::class, ClaudeWriter::class);
    $this->mock(Credentials::class)->shouldReceive('for')->andReturn(['api_key' => 'k']);
    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'Light timber floors']], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 9, 'output_tokens' => 3]])]);
    $reply = app(AiDesk::class)->ask($this->agent, $this->agency->id, Task::ListingPhotos, 'rules', 'Beds: 3', 50, pictures: ['one', 'two']);
    expect($reply->text)->toBe('Light timber floors')->and($reply->left)->toBe(95);
    Http::assertSent(fn (Request $request): bool => count($request['messages'][0]['content']) === 3 && $request['messages'][0]['content'][0]['source'] === ['type' => 'base64', 'media_type' => 'image/webp', 'data' => base64_encode('one')] && str_contains($request['messages'][0]['content'][2]['text'], 'Beds: 3'));
});
