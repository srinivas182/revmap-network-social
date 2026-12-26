<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Tests;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Agency;
use App\Modules\People\People as Roles;
use App\Modules\People\RoleChanged;
use App\Modules\Workflows\Drafter;
use App\Modules\Workflows\Ready;
use App\Modules\Workflows\Run;
use App\Modules\Workflows\Start;
use App\Modules\Workflows\Triggers;
use App\Modules\Workflows\Workflow;
use App\Platform\Events\EventRecorder;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2027-07-07 02:00', 'UTC'));

    foreach (['module.workflows', 'module.tasks', 'leads.on', 'inbox.on', 'inspections.on', 'messages.news', 'module.sellers', 'module.offers', 'module.rentals', 'rewards.on', 'module.ideas'] as $key) {
        app(Features::class)->change($key, Audience::Everyone, 'test');
    }

    $this->join = function (Role $role, ?Agency $agency = null, string $name = 'Noah Reid'): User {
        $user = User::factory()->create(['name' => $name]);
        $agency ??= Agency::query()->create(['name' => 'Coast Realty', 'owner_id' => $user->id]);
        $member = app(Roles::class)->add($user, $role, $agency, 'active');
        $user->forceFill(['last_role' => (string) $member->id])->save();

        return $user;
    };
    $this->owner = ($this->join)(Role::Agency, name: 'Olivia Hart');
    $this->agency = Agency::query()->sole();
    $this->agent = ($this->join)(Role::Agent, $this->agency);
    $this->lead = fn (User $to, int $id = 5, string $name = 'Ben') => app(Notifier::class)->tell($to, new Alert(AlertKind::Lead, "lead.{$id}.1", "New lead: {$name}", '12 Example Street', "/leads/{$id}"));
    $this->make = fn (User $user, array $plan) => $this->actingAs($user)->post('/workflows', ['name' => 'Test', 'trigger' => 'lead.new', 'checks' => [], 'is_on' => true, ...$plan]);
    $this->task = ['type' => 'task', 'to' => 'me', 'words' => 'Call: {news}', 'days' => 1, 'urgent' => true];
    $this->tell = ['type' => 'tell', 'to' => 'me', 'words' => 'Look at {news}'];
});

it('makes a task when a lead comes, once, and starts nothing by itself', function (): void {
    ($this->make)($this->agent, ['steps' => [$this->task, $this->tell]])->assertSessionHasNoErrors();
    ($this->lead)($this->agent);
    ($this->lead)($this->agent);
    ($this->lead)($this->owner);
    expect(DB::table('tasks')->count())->toBe(1)->and(DB::table('tasks')->first())->title->toBe('Call: New lead: Ben')->for_user_id->toBe($this->agent->id)->is_urgent->toBeTrue()->due_on->toBe('2027-07-08')
        ->and(DB::table('alerts')->where('kind', 'flow')->sole())->title->toBe('Look at New lead: Ben')->link->toBe('/leads/5')
        ->and(Run::query()->sole())->status->toBe('done')->done->toBe(2);
    // A workflow about tasks does not hear of tasks that a workflow made.
    ($this->make)($this->agent, ['trigger' => 'task.given', 'steps' => [$this->task]])->assertSessionHasNoErrors();
    ($this->lead)($this->agent, 6);
    expect(DB::table('tasks')->count())->toBe(2);
    $this->get('/workflows')->assertInertia(fn ($page) => $page->has('flows', 2)->where('counts.done', 4)->has('runs', 2));
});

it('waits, and goes on only when nobody looked', function (): void {
    ($this->make)($this->agent, ['steps' => [['type' => 'wait', 'n' => 2, 'unit' => 'hours'], ['type' => 'check', 'is' => 'unread'], $this->task]])->assertSessionHasNoErrors();
    ($this->lead)($this->agent, 5);
    ($this->lead)($this->agent, 6, 'Ana');
    expect(Run::query()->pluck('status')->all())->toBe(['waiting', 'waiting']);
    app(Notifier::class)->seen($this->agent->id, 'lead.5.');
    $this->travel(61)->minutes();
    $this->artisan('workflows:tick');
    expect(DB::table('tasks')->count())->toBe(0);
    $this->travel(60)->minutes();
    $this->artisan('workflows:tick');
    $this->artisan('workflows:tick');
    expect(DB::table('tasks')->pluck('title')->all())->toBe(['Call: New lead: Ana'])->and(Run::query()->orderBy('id')->pluck('status')->all())->toBe(['stopped', 'done']);
});

it('watches the team for the owner, and tells the agent', function (): void {
    ($this->make)($this->owner, ['is_team' => true, 'steps' => [['type' => 'tell', 'to' => 'me', 'words' => '{who}: {news}'], ['type' => 'task', 'to' => 'them', 'words' => 'Answer now', 'days' => 0, 'urgent' => true]]])->assertSessionHasNoErrors();
    $stranger = ($this->join)(Role::Agent, name: 'Someone Else');
    ($this->lead)($stranger);
    expect(Run::query()->count())->toBe(0);
    ($this->lead)($this->agent);
    expect(DB::table('alerts')->where(['kind' => 'flow', 'user_id' => $this->owner->id])->value('title'))->toBe("{$this->agent->name}: New lead: Ben")
        ->and(DB::table('tasks')->sole())->for_user_id->toBe($this->agent->id)->by_user_id->toBe($this->owner->id)->kind->toBe('team');
    // An agent cannot watch the team, nor give work to others.
    ($this->make)($this->agent, ['is_team' => true, 'steps' => [['type' => 'task', 'to' => (string) $this->owner->id, 'words' => 'x']]])->assertSessionHasErrors('steps.0');
    ($this->make)($this->owner, ['steps' => [['type' => 'tell', 'to' => (string) $stranger->id, 'words' => 'x']]])->assertSessionHasErrors('steps.0');
});

it('stops when someone leaves, or switches it off', function (): void {
    $wait = ['type' => 'wait', 'n' => 1, 'unit' => 'hours'];
    ($this->make)($this->agent, ['steps' => [$wait, $this->task]])->assertSessionHasNoErrors();
    ($this->lead)($this->agent);
    DB::table('memberships')->where('user_id', $this->agent->id)->update(['status' => 'ended']);
    $this->travel(2)->hours();
    $this->artisan('workflows:tick');
    expect(Run::query()->sole())->status->toBe('stopped')->and(DB::table('tasks')->count())->toBe(0);

    ($this->make)($this->owner, ['steps' => [$wait, $this->task]])->assertSessionHasNoErrors();
    ($this->lead)($this->owner);
    $flow = Workflow::query()->where('user_id', $this->owner->id)->sole();
    $this->put("/workflows/{$flow->id}/switch", ['on' => false]);
    $this->travel(2)->hours();
    $this->artisan('workflows:tick');
    expect(DB::table('tasks')->count())->toBe(0);
});

it('answers a person once, says that it is automatic, and leaves them waiting for a real answer', function (): void {
    ($this->make)($this->agent, ['trigger' => 'chat.new', 'steps' => [['type' => 'answer', 'words' => 'Hi {first}, about {home}: I call you soon.']]])->assertSessionHasNoErrors();
    $asker = User::factory()->create(['name' => 'Ben Taylor']);
    $thread = DB::table('threads')->insertGetId(['kind' => 'chat', 'topic' => 'agent', 'about' => '12 Example Street', 'name' => 'Ben Taylor', 'waits_since' => now(), 'last_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('thread_people')->insert([['thread_id' => $thread, 'user_id' => $asker->id, 'side' => 'asker'], ['thread_id' => $thread, 'user_id' => $this->agent->id, 'side' => 'agent']]);
    $write = fn (string $key) => app(Notifier::class)->tell($this->agent, new Alert(AlertKind::Chat, "chat.{$thread}.{$key}", 'Ben Taylor wrote to you', null, "/messages/{$thread}"));
    $write('0');
    $write('1');
    $sent = DB::table('thread_messages')->where('thread_id', $thread)->get();
    expect($sent)->toHaveCount(1)->and($sent[0]->words)->toBe('Hi Ben, about 12 Example Street: I call you soon.')->and($sent[0]->is_auto)->toBeTrue()
        ->and(DB::table('threads')->find($thread))->waits_since->not->toBeNull()->first_answer->toBeNull();
    // Nobody can answer in a conversation that is not theirs.
    expect(app(Conversations::class)->auto($thread, $this->owner, 'x'))->toBeFalse();
});

it('goes by the clock, once on its day', function (): void {
    // Wednesday 7 July 2027, 12:00 in Melbourne.
    ($this->make)($this->agent, ['trigger' => 'time.week', 'clock' => ['at' => '12:30', 'days' => [3]], 'steps' => [$this->task]])->assertSessionHasNoErrors();
    ($this->make)($this->agent, ['name' => 'Too late today', 'trigger' => 'time.week', 'clock' => ['at' => '11:45', 'days' => [3]], 'steps' => [$this->task]])->assertSessionHasNoErrors();
    ($this->make)($this->agent, ['trigger' => 'time.week', 'clock' => ['at' => '25:00', 'days' => []], 'steps' => [$this->task]])->assertSessionHasErrors('clock');
    $this->artisan('workflows:tick');
    expect(DB::table('tasks')->count())->toBe(0);
    $this->travel(31)->minutes();
    $this->artisan('workflows:tick');
    $this->artisan('workflows:tick');
    expect(DB::table('tasks')->count())->toBe(1);
    $this->travel(7)->days();
    $this->artisan('workflows:tick');
    expect(DB::table('tasks')->count())->toBeGreaterThan(1);
});

it('checks words, hours over midnight and days', function (): void {
    $at = fn (string $time): CarbonImmutable => CarbonImmutable::parse($time, 'Australia/Melbourne');
    $night = [['what' => 'hours', 'is' => 'in', 'from' => '18:00', 'to' => '08:00']];
    expect(Start::fits($night, 'x', $at('2027-07-07 23:00')))->toBeTrue()->and(Start::fits($night, 'x', $at('2027-07-07 07:59')))->toBeTrue()->and(Start::fits($night, 'x', $at('2027-07-07 08:00')))->toBeFalse()
        ->and(Start::fits([['what' => 'words', 'is' => 'has', 'value' => 'geelong']], 'A home in Geelong', $at('2027-07-07 12:00')))->toBeTrue()
        ->and(Start::fits([['what' => 'words', 'is' => 'not', 'value' => 'geelong']], 'A home in Geelong', $at('2027-07-07 12:00')))->toBeFalse()
        ->and(Start::fits([['what' => 'days', 'is' => 'weekend']], 'x', $at('2027-07-10 12:00')))->toBeTrue();
});

it('switches itself off when it runs far too often', function (): void {
    ($this->make)($this->agent, ['steps' => [$this->tell]])->assertSessionHasNoErrors();
    $flow = Workflow::query()->sole();
    DB::table('workflow_runs')->insert(array_map(fn (int $at): array => ['workflow_id' => $flow->id, 'source' => "x{$at}", 'facts' => '{}', 'log' => '[]', 'status' => 'done', 'created_at' => now()], range(1, Start::MOST_A_DAY)));
    ($this->lead)($this->agent);
    expect($flow->refresh())->is_on->toBeFalse()->why_off->toContain('200');
});

it('keeps each role to itself, and refuses what does not fit', function (): void {
    ($this->make)($this->agent, ['steps' => [$this->task]]);
    $flow = Workflow::query()->sole();
    $this->actingAs($this->owner)->get("/workflows/{$flow->id}")->assertNotFound();
    $this->delete("/workflows/{$flow->id}")->assertNotFound();
    ($this->make)($this->agent, ['trigger' => 'sre.paid', 'steps' => [$this->task]])->assertSessionHasErrors('trigger');
    ($this->make)($this->agent, ['steps' => []])->assertSessionHasErrors('steps');
    ($this->make)($this->agent, ['steps' => [['type' => 'letter', 'key' => 'own.1']]])->assertSessionHasErrors('steps.0');
    ($this->make)($this->agent, ['trigger' => 'visit.any', 'steps' => [['type' => 'answer', 'words' => 'x']]])->assertSessionHasErrors('steps.0');
    ($this->make)($this->agent, ['steps' => [['type' => 'evil']]])->assertSessionHasErrors('steps.0');
    ($this->lead)($this->agent);
    $this->actingAs($this->agent)->postJson('/workflows/try', ['trigger' => 'lead.new', 'steps' => [$this->task]])->assertJson(['total' => 1, 'some' => [['title' => 'New lead: Ben']]]);
    $this->postJson('/workflows/try', ['trigger' => 'lead.new', 'checks' => [['what' => 'words', 'is' => 'has', 'value' => 'zzz']], 'steps' => [$this->task]])->assertJson(['total' => 0]);
});

it('starts for SRE when someone joins', function (): void {
    $admin = \staff();
    ($this->make)($admin, ['trigger' => 'sre.joined', 'checks' => [['what' => 'words', 'is' => 'has', 'value' => 'Socialiser']], 'steps' => [$this->task]])->assertSessionHasNoErrors();
    $new = User::factory()->create(['name' => 'Zoe Page']);
    app(EventRecorder::class)->record(new RoleChanged($new->id, 9, 'socialiser', null, 'active'));
    app(EventRecorder::class)->record(new RoleChanged($new->id, 10, 'agent', null, 'active'));
    expect(DB::table('tasks')->sole())->title->toBe('Call: Zoe Page starts as Socialiser')->link->toBe("/admin/people/{$new->id}");
});

it('has ready ones that are right for each role, and finds them by words', function (): void {
    foreach (Ready::all() as $key => $one) {
        expect(Triggers::all())->toHaveKey($one['trigger']);
        $role = Role::tryFrom($one['roles'][0] ?? 'buyer');
        $user = match ($role) {
            Role::Admin => \staff(), Role::Agency => $this->owner, Role::Agent => $this->agent, default => null
        };

        if ($user !== null) {
            ($this->make)($user, [...$one, 'name' => $key])->assertSessionHasNoErrors();
        }
    }

    expect(Ready::like('answer leads after hours in the evening', Ready::all())[0])->toBe('fast-answer')->and(Ready::like('blub', Ready::all()))->toBe([])
        ->and(Drafter::json('Here: {"trigger": "lead.new", "steps": []} ok'))->toBe(['trigger' => 'lead.new', 'steps' => []])->and(Drafter::json('{"trigger": "", "steps": []}'))->toBeNull()->and(Drafter::json('no'))->toBeNull();
    $this->actingAs($this->agent)->postJson('/workflows/draft', ['wish' => 'answer leads in the evening'])->assertOk()->assertJson(['built' => false, 'like' => ['fast-answer']]);
    $this->get('/workflows/new?ready=fast-answer')->assertInertia(fn ($page) => $page->component('workflows/edit')->where('start.trigger', 'lead.new')->has('start.steps', 4));
});
