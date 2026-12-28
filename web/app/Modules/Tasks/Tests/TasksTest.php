<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Leads\Board;
use App\Modules\Leads\Lead;
use App\Modules\Leads\Stage;
use App\Modules\People\Agency;
use App\Modules\People\Contracts\Memberships;
use App\Modules\People\Membership;
use App\Modules\People\People as Roles;
use App\Modules\Tasks\Contracts\NewTask;
use App\Modules\Tasks\Contracts\TaskBook;
use App\Modules\Tasks\Job;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Support\PlainTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    // A Wednesday morning in Melbourne, when it is still Tuesday in London.
    $this->travelTo(CarbonImmutable::parse('2027-06-02 08:00', 'Australia/Melbourne'));
    Mail::fake();

    foreach (['module.tasks', 'leads.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }

    $this->boss = User::factory()->create(['name' => 'Olivia Hart']);
    $this->agency = Agency::query()->create(['name' => 'Coast Realty', 'owner_id' => $this->boss->id]);
    $join = function (User $user, Role $role): User {
        $member = app(Roles::class)->add($user, $role, $this->agency, 'active');
        $user->forceFill(['last_role' => (string) $member->id])->save();

        return $user;
    };
    $join($this->boss, Role::Agency);
    $this->noah = $join(User::factory()->create(['name' => 'Noah Reid']), Role::Agent);
    $this->priya = $join(User::factory()->create(['name' => 'Priya Shah']), Role::Agent);
    $this->mia = User::factory()->create(['name' => 'Mia Chen']);
    app(Memberships::class)->join($this->mia, Role::Buyer);
    $this->make = fn (User $by, array $with = []) => $this->actingAs($by)->post('/tasks', ['title' => 'Call the seller', ...$with]);
    $this->alerts = fn (User $user): array => DB::table('alerts')->where('user_id', $user->id)->orderBy('id')->pluck('title')->all();
});

it('reads a day and a time from plain words', function (string $words, string $title, ?string $day, ?string $time, bool $isUrgent = false, ?string $repeats = null): void {
    expect(PlainTime::read($words, CarbonImmutable::parse('2027-06-02')))->toBe(['title' => $title, 'due_on' => $day, 'due_at' => $time, 'is_urgent' => $isUrgent, 'repeats' => $repeats]);
})->with([
    ['call Mia tomorrow 3pm', 'Call Mia', '2027-06-03', '15:00'], ['Call Mia tomorrow at 3:30 pm, urgent', 'Call Mia', '2027-06-03', '15:30', true], ['Send report on Friday', 'Send report', '2027-06-04', null], ['Ring Tom wed', 'Ring Tom', '2027-06-09', null],
    ['Show the 3 bed home', 'Show the 3 bed home', null, null], ['Clean the sun room', 'Clean the sun room', null, null], ['Open home on sat at 10am', 'Open home', '2027-06-05', '10:00'], ['Pay the bill 14 March', 'Pay the bill', '2028-03-14', null], ['Settle on 15/06', 'Settle', '2027-06-15', null], ['Meet 31/02', 'Meet', null, null],
    ['Team meeting every monday 9am', 'Team meeting', '2027-06-07', '09:00', false, 'week'], ['Check leads daily', 'Check leads', '2027-06-02', null, false, 'day'], ['Follow up in 2 weeks', 'Follow up', '2027-06-16', null], ['Look at 12 Bay Road today', 'Look at 12 Bay Road', '2027-06-02', null], ['call at 00:99pm', 'Call', null, null], ['Monthly report', 'Monthly report', null, null, false, null],
]);

it('adds a task from one line, for the right day in Australia', function (): void {
    $this->actingAs($this->mia)->post('/tasks/quick', ['words' => 'Talk to the bank today 4pm'])->assertRedirect();
    expect(Job::query()->sole())->title->toBe('Talk to the bank')->due_on->toDateString()->toBe('2027-06-02')->for_user_id->toBe($this->mia->id);
    $this->post('/tasks/quick', ['words' => 'tomorrow 3pm'])->assertSessionHasErrors('words');
    $page = $this->get('/tasks')->assertOk();
    expect($page->inertiaProps('counts.today'))->toBe(1)->and($page->inertiaProps('jobs.0.when'))->toBe('today')->and($page->inertiaProps('hasTeam'))->toBeFalse();
});

it('lets an agency give a task to its team, and tells both', function (): void {
    ($this->make)($this->boss, ['for' => $this->noah->id, 'due_on' => '2027-06-02', 'steps' => ['Find the number', 'Call']])->assertSessionHasNoErrors();
    $job = Job::query()->sole();
    expect($job->kind)->toBe('team')->and(($this->alerts)($this->noah))->toBe(['Olivia gave you a task: Call the seller']);

    // A question goes back to whoever gave it; the answer takes the mark away.
    $this->actingAs($this->noah)->postJson("/tasks/{$job->id}/notes", ['words' => 'Which seller?', 'asks' => true])->assertOk()->assertJsonPath('isAsked', true)->assertJsonPath('mayChange', false);
    expect(($this->alerts)($this->boss))->toBe(['Noah has a question about a task']);
    $this->actingAs($this->boss)->postJson("/tasks/{$job->id}/notes", ['words' => 'Mrs Nolan'])->assertJsonPath('isAsked', false);
    $this->actingAs($this->noah)->postJson("/tasks/{$job->id}/step", ['step' => 0, 'done' => true])->assertJsonPath('steps.done', 1);
    $this->postJson("/tasks/{$job->id}/step", ['step' => 9, 'done' => true])->assertNotFound();

    // The agent may do it and move it, and not change what it says or take it away.
    $this->put("/tasks/{$job->id}", ['title' => 'Nothing'])->assertForbidden();
    $this->delete("/tasks/{$job->id}")->assertForbidden();
    $this->put("/tasks/{$job->id}/done", ['done' => true])->assertRedirect();
    expect($job->refresh()->done_by)->toBe($this->noah->id)->and(array_slice(($this->alerts)($this->boss), -1))->toBe(['Noah finished: Call the seller']);
    // A colleague does not see it.
    $this->actingAs($this->priya)->getJson("/tasks/{$job->id}")->assertNotFound();
});

it('gives tasks only to people who belong to the giver', function (): void {
    ($this->make)($this->noah, ['for' => $this->mia->id])->assertSessionHasErrors('for');
    ($this->make)($this->noah, ['for' => $this->priya->id])->assertSessionHasErrors('for');
    ($this->make)($this->mia, ['for' => $this->noah->id])->assertSessionHasErrors('for');
    $board = Board::ofAgency($this->agency->id);
    $stage = Board::stages($board)->first() ?? Stage::query()->where('board', $board)->firstOrFail();
    Lead::query()->create(['board' => $board, 'stage_id' => $stage->id, 'kind' => 'home', 'about' => '1 Bay Road', 'agent_id' => $this->noah->id, 'person_id' => $this->mia->id, 'name' => 'Mia Chen', 'agreed' => 'x', 'moved_at' => now()]);
    expect($this->actingAs($this->noah)->getJson('/tasks/people')->json('clients.0.name'))->toBe('Mia Chen');
    ($this->make)($this->noah, ['for' => $this->mia->id, 'title' => 'Send your papers', 'about' => 'Mia Chen, 1 Bay Road', 'link' => '/leads/1'])->assertSessionHasNoErrors();
    $job = Job::query()->sole();
    // The buyer sees the task, and not the address of the lead in the office.
    expect($this->actingAs($this->mia)->getJson("/tasks/{$job->id}")->assertOk()->json())->toMatchArray(['link' => null, 'mayAsk' => true, 'by' => 'Noah Reid'])->and($this->actingAs($this->noah)->getJson("/tasks/{$job->id}")->json('link'))->toBe('/leads/1');
    ($this->make)($this->noah, ['link' => 'https://evil.test'])->assertSessionHasErrors('link');
    // The team page of the agency shows the team, not what an agent agreed with a buyer.
    expect($this->actingAs($this->boss)->get('/tasks?who=team')->inertiaProps('jobs'))->toBe([]);
    $this->getJson("/tasks/{$job->id}")->assertNotFound();
});

it('makes the next one when a task comes back, once', function (): void {
    ($this->make)($this->noah, ['due_on' => '2027-06-02', 'repeats' => 'week', 'steps' => ['One']]);
    $job = Job::query()->sole();
    $job->update(['due_on' => '2027-05-20']);
    $job->update(['steps' => [['text' => 'One', 'done' => true]]]);
    $this->put("/tasks/{$job->id}/done", ['done' => true]);
    $this->put("/tasks/{$job->id}/done", ['done' => true]);
    $next = Job::query()->whereNull('done_at')->sole();
    // It was late, so the next one counts from today and does not start late.
    expect($next->due_on->toDateString())->toBe('2027-06-09')->and($next->steps)->toEqual([['text' => 'One', 'done' => false]]);
});

it('counts late tasks in the menu, on the first page and in one email a morning', function (): void {
    foreach ([['7 Test Avenue: call', '2027-06-01'], ['Report', '2027-06-02'], ['Later', '2027-06-20']] as [$title, $day]) {
        ($this->make)($this->noah, ['title' => $title, 'due_on' => max($day, '2027-06-02')]);
        Job::query()->where('title', $title)->update(['due_on' => $day]);
    }

    // A new task cannot be late already.
    ($this->make)($this->noah, ['title' => 'Too late', 'due_on' => '2027-06-01'])->assertSessionHasErrors('due_on');

    $page = $this->get('/dashboard')->assertOk();
    // "7 Test Avenue" is one task, not seven.
    expect($page->inertiaProps('todo')['/tasks'])->toBe(2)->and(array_column($page->inertiaProps('tasks'), 'title'))->toContain('7 Test Avenue: call');
    $this->artisan('tasks:morning')->assertSuccessful();
    $this->artisan('tasks:morning')->assertSuccessful();
    expect(($this->alerts)($this->noah))->toBe(['Your tasks: 1 for today and 1 late'])->and(($this->alerts)($this->mia))->toBe([]);
});

it('gives open team tasks to the next person when someone leaves', function (): void {
    ($this->make)($this->boss, ['for' => $this->noah->id]);
    ($this->make)($this->noah, ['title' => 'My own']);
    app(Roles::class)->setStatus(Membership::query()->where('user_id', $this->noah->id)->where('role', 'agent')->sole(), 'ended', 'Left');
    expect(Job::query()->where('kind', 'team')->sole()->for_user_id)->toBe($this->boss->id)->and(Job::query()->where('title', 'My own')->sole()->for_user_id)->toBe($this->noah->id);
});

it('lets HQ give tasks to its own staff only', function (): void {
    [$ann, $bob] = [User::factory()->create(['name' => 'Ann HQ']), User::factory()->create(['name' => 'Bob HQ'])];
    User::query()->whereKey([$ann->id, $bob->id])->update(['is_staff' => true]);
    ($this->make)($ann->refresh(), ['for' => $bob->id])->assertSessionHasNoErrors();
    ($this->make)($ann, ['for' => $this->noah->id])->assertSessionHasErrors('for');
    expect(Job::query()->sole()->kind)->toBe('staff')->and($this->actingAs($ann)->get('/tasks?who=team')->inertiaProps('team.0.name'))->toBe('Bob HQ');
});

it('makes a task of a workflow once, and none while tasks are off', function (): void {
    $give = fn (): ?int => app(TaskBook::class)->give(new NewTask($this->noah->id, 'Call the new lead', key: 'flow.1.lead.7', steps: ['Call', 'Write']));
    expect($give())->toBe($give())->and(Job::query()->count())->toBe(1);
    app(Features::class)->change('module.tasks', Audience::Off, 'test');
    expect(app(TaskBook::class)->give(new NewTask($this->noah->id, 'Another')))->toBeNull();
    $this->actingAs($this->noah)->get('/tasks')->assertNotFound();
});
