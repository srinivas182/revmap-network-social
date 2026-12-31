<?php

declare(strict_types=1);

namespace App\Modules\Reports\Tests;

use App\Models\User;
use App\Modules\Assistant\Contracts\Writer;
use App\Modules\Leads\Board;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\People\Agency;
use App\Modules\People\Membership;
use App\Modules\People\Office;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00', 'Australia/Melbourne'));
    foreach (['reports.on', 'leads.on', 'assistant.tools'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }
    $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    $this->office = Office::query()->create(['agency_id' => $this->agency->id, 'name' => 'Geelong'])->id;
    $this->as = function (User $user, Role $role, ?int $office = null): User {
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $this->agency, 'active', office: $office)->id])->save();

        return $user;
    };
    ($this->as)($this->owner, Role::Agency);
    $this->mia = ($this->as)(User::factory()->create(['name' => 'Mia Chen']), Role::Agent, $this->office);
    $this->tom = ($this->as)(User::factory()->create(['name' => 'Tom Reed']), Role::Agent);
    $home = fn (User $agent, string $status, array $with = []): Listing => Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $agent->id, 'kind' => 'residential', 'status' => $status, 'published_at' => now()->subDays(40), 'suburb' => 'Geelong', ...$with]);
    $board = Board::ofAgency($this->agency->id);
    $stages = Board::stages($board);
    $lead = fn (User $agent, Listing $about, int $daysAgo, ?int $minutes, string $kind = 'open'): bool => tap(Lead::query()->create(['board' => $board, 'stage_id' => $stages->firstWhere('kind', $kind)->id, 'kind' => 'home', 'subject_id' => $about->id, 'about' => 'A home', 'agent_id' => $agent->id, 'name' => 'Ben Buyer', 'agreed' => 'Yes', 'moved_at' => now(), 'ended_at' => $kind === 'won' ? now()->subDay() : null]))->forceFill(['created_at' => now()->subDays($daysAgo), 'answered_at' => $minutes === null ? null : now()->subDays($daysAgo)->addMinutes($minutes)])->save();
    $this->liked = $home($this->mia, 'active');
    $this->quiet = $home($this->tom, 'active');
    $home($this->mia, 'sold', ['sold_on' => '2027-02-20', 'sold_price' => 700000]);
    $home($this->mia, 'sold', ['sold_on' => '2027-01-20', 'sold_price' => 500000]);
    $home($this->tom, 'draft', ['published_at' => null]);
    $this->liked->visits()->createMany([['starts_at' => now()->subDays(3), 'ends_at' => now()->subDays(3)->addHour()], ['starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]]);
    $lead($this->mia, $this->liked, 5, 20);
    $lead($this->mia, $this->liked, 6, 40, 'won');
    $lead($this->tom, $this->liked, 2, null);
    $lead($this->tom, $this->quiet, 45, 600);
    // Another agency never shows here.
    $other = Agency::query()->create(['name' => 'Hill Homes', 'owner_id' => $this->owner->id]);
    Listing::query()->create(['agency_id' => $other->id, 'kind' => 'residential', 'status' => 'active', 'published_at' => now()]);
});

it('counts what really happened, and compares it with the days before', function (): void {
    $page = $this->actingAs($this->owner)->get('/results')->assertOk();
    // Every home of the agency stands once in the overview, drafts too.
    expect(array_sum(array_column($page->inertiaProps('status'), 'value')))->toBe(Listing::query()->where('agency_id', $this->agency->id)->count())
        ->and(array_sum($page->inertiaProps('types')))->toBe($page->inertiaProps('now.leads'));
    expect($page->inertiaProps('now'))->toBe(['market' => 2, 'added' => 0, 'sold' => 1, 'value' => 700000, 'opens' => 1, 'leads' => 3, 'waiting' => 1, 'won' => 1, 'wait' => 30])
        ->and($page->inertiaProps('before.sold'))->toBe(1)->and($page->inertiaProps('before.leads'))->toBe(1)
        ->and($page->inertiaProps('people.0'))->toMatchArray(['name' => 'Mia Chen', 'sold' => 1, 'market' => 1, 'wait' => 30])
        ->and($page->inertiaProps('quiet'))->toHaveCount(1)->and($page->inertiaProps('quiet.0.id'))->toBe($this->quiet->id)
        ->and(collect($page->inertiaProps('months'))->firstWhere('at', '2027-02'))->toBe(['at' => '2027-02', 'sold' => 1, 'leads' => 3]);
});

it('shows an agent the same homes as their own list, also those that another agent leads', function (): void {
    $this->quiet->update(['with_agents' => [$this->mia->id]]);
    $page = $this->actingAs($this->mia)->get('/results')->assertOk();
    $mine = collect($page->inertiaProps('status'))->pluck('value', 'key');
    $list = Listing::query()->where(fn ($any) => $any->where('agent_id', $this->mia->id)->orWhereJsonContains('with_agents', $this->mia->id));
    expect($mine['active'])->toBe(2)->and($mine['sold'])->toBe(2)->and($mine['draft'])->toBe(0)->and($mine->sum())->toBe($list->count())->and($page->inertiaProps('shared'))->toBe(1)
        ->and($page->inertiaProps('now.market'))->toBe(1);
    expect($this->actingAs($this->owner)->get('/results')->inertiaProps('shared'))->toBe(0);
});

it('opens exactly the records behind each number', function (): void {
    $this->actingAs($this->owner);

    foreach ([30, 90, 365] as $days) {
        $page = $this->get("/results?days={$days}");

        foreach (['market', 'added', 'sold', 'opens', 'leads', 'waiting', 'won'] as $what) {
            expect($this->get("/results/records?what={$what}&days={$days}")->inertiaProps('records'))->toHaveCount($page->inertiaProps("now.{$what}"));

            foreach ($page->inertiaProps('people') as $one) {
                expect($this->get("/results/records?what={$what}&days={$days}&agent={$one['id']}")->inertiaProps('records'))->toHaveCount($one[$what]);
            }
        }
    }

    $this->get('/results/records?what=secrets')->assertSessionHasErrors('what');
    $this->get('/results/records?what=sold&agent='.User::factory()->create()->id)->assertNotFound();
});

it('shows an agent only their own numbers, and an office only its people', function (): void {
    $this->actingAs($this->owner)->get("/results?office={$this->office}")->assertInertia(fn ($page) => $page->where('now.market', 1)->where('now.leads', 2)->has('people', 1));
    $this->actingAs($this->tom)->get('/results')->assertInertia(fn ($page) => $page->where('now.market', 1)->where('now.sold', 0)->where('now.leads', 1)->has('people', 1)->where('seesAll', false));
    $this->get("/results/records?what=sold&agent={$this->mia->id}")->assertNotFound();
    $this->postJson('/results/notes')->assertForbidden();
});

it('keeps the sales of someone who left', function (): void {
    Mail::fake();
    app(People::class)->setStatus(Membership::query()->where('user_id', $this->mia->id)->sole(), 'ended');
    $this->actingAs($this->owner)->get('/results')->assertInertia(fn ($page) => $page->where('people.0.name', 'Mia Chen')->where('people.0.here', false)->where('people.0.sold', 1)->where('now.sold', 1)->where('now.market', 2));
});

it('drafts meeting notes without sending a name', function (): void {
    $this->mock(Writer::class, function ($writer): void {
        $writer->shouldReceive('isReady')->andReturnTrue();
        $writer->shouldReceive('write')->once()->withArgs(fn (string $rules, string $facts): bool => str_contains($facts, 'Agent 1:') && ! str_contains($facts, 'Mia') && ! str_contains($facts, 'Tom') && ! str_contains($facts, 'Olivia'))->andReturn(['text' => "Going well\n- Agent 1 sold a home.", 'in' => 1, 'out' => 1]);
    });
    $this->actingAs($this->owner)->postJson('/results/notes', ['days' => 30])->assertJson(['text' => "Going well\n- Mia Chen sold a home.", 'left' => 98]);
});
