<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Tests;

use App\Models\User;
use App\Modules\Assistant\Contracts\Writer;
use App\Modules\Assistant\Hands;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Tasks\Job;
use App\Modules\Workflows\Workflow;
use App\Platform\Answers\Asker;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 00:30', 'UTC'));
    Mail::fake();

    foreach (['leads.on', 'site.public', 'assistant.ask', 'inspections.on', 'inbox.on', 'wallet.on', 'support.on', 'assistant.tools', 'module.tasks', 'module.workflows'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    $this->written = null;
    $this->facts = [];
    $this->mock(Writer::class, function ($writer): void {
        $writer->shouldReceive('isReady')->andReturnUsing(fn (): bool => $this->written !== null);
        $writer->shouldReceive('write')->andReturnUsing(function (string $rules, string $facts): array {
            $this->facts[] = $facts;

            return ['text' => $this->written, 'in' => 1000, 'out' => 100];
        });
    });
    $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    $this->as = function (User $user, Role $role, ?Agency $agency = null): User {
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, 'active')->id])->save();

        return $user;
    };
    ($this->as)($this->owner, Role::Agency, $this->agency);
    $this->mia = ($this->as)(User::factory()->create(['name' => 'Mia Chen']), Role::Agent, $this->agency);
    $this->tom = ($this->as)(User::factory()->create(['name' => 'Tom Reed']), Role::Agent, $this->agency);
    $this->home = Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->mia->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 800000, 'headline' => 'Bright', 'published_at' => now()]);
    $this->lead = function (string $name): Lead {
        $this->postJson("/ask/home/{$this->home->id}", ['name' => $name, 'email' => str($name)->slug('.').'@example.test', 'phone' => null, 'message' => 'Is the shed included?', 'wants' => ['question'], 'agree' => true, 'agreement' => $this->getJson("/ask/home/{$this->home->id}")->json('agreement')])->assertSuccessful();

        return Lead::query()->where('name', $name)->latest('id')->firstOrFail();
    };
    $this->say = fn (User $who, string $words, array $with = []): array => $this->actingAs($who)->postJson('/assistant/ask', ['question' => $words, 'office' => true, 'chat' => 'chat-1234567', ...$with])->assertOk()->json();
    $this->press = fn (User $who, array $answer, int $which = 0) => $this->actingAs($who)->postJson('/assistant/do', ['token' => $answer['plans'][$which]['token']]);
});

it('says which tasks are due today, on any page and without AI', function (): void {
    Job::query()->create(['title' => 'Print the brochures', 'for_user_id' => $this->owner->id, 'by_user_id' => $this->owner->id, 'due_on' => '2027-02-01']);
    Job::query()->create(['title' => 'Send the contract', 'for_user_id' => $this->owner->id, 'by_user_id' => $this->owner->id, 'due_on' => '2027-01-30']);
    Job::query()->create(['title' => 'Later', 'for_user_id' => $this->owner->id, 'by_user_id' => $this->owner->id, 'due_on' => '2027-02-09']);
    Job::query()->create(['title' => 'Of Mia', 'for_user_id' => $this->mia->id, 'by_user_id' => $this->mia->id, 'due_on' => '2027-02-01']);

    // His own words, with his own typing mistake.
    $answer = ($this->say)($this->owner, 'what tasks are due fo today', ['at' => '/share']);
    expect($answer['text'])->toBe('You have 2 tasks for today. 1 of them is late.')->and(array_column($answer['items'], 'title'))->toEqualCanonicalizing(['Print the brochures', 'Send the contract'])->and($answer['plans'])->toBe([]);
    expect(array_column(($this->say)($this->mia, 'show my tasks')['items'], 'title'))->toBe(['Of Mia']);
    expect(($this->say)($this->tom, 'What is overdue? any late tasks')['text'])->toBe('Nothing is late. Well done.');
});

it('makes a task only after the button, once, and only for the person who saw it', function (): void {
    $answer = ($this->say)($this->owner, 'Create a task to call Mia tomorrow at 3pm');
    expect($answer['plans'])->toHaveCount(1)->and($answer['plans'][0]['title'])->toBe('New task')->and(collect($answer['plans'][0]['lines'])->pluck('value', 'label')->all())->toBe(['Task' => 'Call Mia', 'When' => 'Tomorrow, 2 February, 3:00 pm']);
    expect(Job::query()->count())->toBe(0);
    ($this->press)($this->mia, $answer)->assertJsonValidationErrors(['token' => 'This button is too old']);

    $answer = ($this->say)($this->owner, 'remind me on friday to send the keys');
    ($this->press)($this->owner, $answer)->assertOk()->assertJsonPath('text', 'Added to your tasks.');
    expect(Job::query()->sole()->only(['title', 'for_user_id']))->toBe(['title' => 'Send the keys', 'for_user_id' => $this->owner->id])->and(Job::query()->sole()->due_on->toDateString())->toBe('2027-02-05');
    ($this->press)($this->owner, $answer)->assertJsonValidationErrors('token');
    expect(Job::query()->count())->toBe(1);

    ($this->press)($this->owner, ($this->say)($this->owner, 'Create a task for Tom to order the sign'))->assertOk()->assertJsonPath('text', 'Tom has it now.');
    expect(Job::query()->where('for_user_id', $this->tom->id)->sole()->title)->toBe('Order the sign');
    // An agent gives no work to a colleague.
    expect(($this->say)($this->mia, 'Create a task for Tom to order the sign'))->plans->toBe([])->text->toContain('nobody called Tom');

    ($this->press)($this->owner, ($this->say)($this->owner, 'move the keys task to monday'))->assertOk();
    ($this->press)($this->owner, ($this->say)($this->owner, 'mark the keys task as done'))->assertOk();
    expect(Job::query()->where('for_user_id', $this->owner->id)->sole())->due_on->toDateString()->toBe('2027-02-08')->done_at->not->toBeNull();
});

it('asks for what is missing, and takes the next words as the answer', function (): void {
    expect(($this->say)($this->owner, 'Create a task')['text'])->toStartWith('What must be done?');
    $answer = ($this->say)($this->owner, 'order photos for bay road tomorrow');
    expect($answer['plans'][0]['lines'][0]['value'])->toBe('Order photos for bay road');

    // A new question is not the answer to it.
    ($this->say)($this->owner, 'Create a task');
    expect(($this->say)($this->owner, 'Do I have new messages?')['plans'])->toBe([]);
});

it('writes a note, moves, gives and answers a lead', function (): void {
    $ben = ($this->lead)('Ben Buyer');
    expect(($this->say)($this->mia, 'Which leads wait for me?'))->text->toBe('You have 1 lead waiting for an answer.')->items->toHaveCount(1);

    ($this->press)($this->mia, ($this->say)($this->mia, 'Add a note to Ben: wants a garden'))->assertOk()->assertJsonPath('href', "/enquiries/{$ben->id}");
    // On the page of the lead no name is needed.
    ($this->press)($this->mia, ($this->say)($this->mia, 'add note: call after 5', ['at' => "/leads/{$ben->id}"]))->assertOk();
    expect(DB::table('lead_events')->where('lead_id', $ben->id)->where('kind', 'note')->orderBy('id')->pluck('words')->all())->toBe(['wants a garden', 'call after 5']);

    $answer = ($this->say)($this->mia, 'move Ben to won');
    expect($answer['plans'][0]['title'])->toBe('Move a lead')->and($ben->refresh()->stage->kind)->toBe('open');
    ($this->press)($this->mia, $answer)->assertOk();
    expect($ben->refresh()->stage->kind)->toBe('won')->and($ben->ended_at)->not->toBeNull()->and($ben->answered_at)->not->toBeNull();

    ($this->press)($this->owner, ($this->say)($this->owner, 'give Ben to Tom'))->assertOk();
    expect($ben->refresh()->agent_id)->toBe($this->tom->id);
    // Now it is not the lead of Mia any more.
    expect(($this->say)($this->mia, 'move Ben to lost'))->plans->toBe([])->text->toBe('I found no lead called Ben.');
});

it('lets the person choose when more than one fits', function (): void {
    ($this->lead)('Ben Buyer');
    $other = ($this->lead)('Ben Baker');
    $answer = ($this->say)($this->mia, 'Add a note to Ben: likes the pool');
    expect($answer['text'])->toBe('I found more than one. Which one?')->and($answer['plans'])->toHaveCount(2);
    $which = array_search('Ben Baker', array_map(fn (array $one): string => $one['lines'][0]['value'], $answer['plans']), true);
    ($this->press)($this->mia, $answer, $which)->assertOk();
    expect(DB::table('lead_events')->where('kind', 'note')->pluck('lead_id')->all())->toBe([$other->id]);
});

it('builds a workflow from plain words, with and without AI', function (): void {
    $answer = ($this->say)($this->mia, 'Create a workflow that reminds me when a new lead waits for two hours');
    expect($answer['plans'][0]['title'])->toBe('A ready workflow that fits')->and(Workflow::query()->count())->toBe(0);
    ($this->press)($this->mia, $answer)->assertOk();
    expect(Workflow::query()->sole())->is_on->toBeTrue()->user_id->toBe($this->mia->id);

    $this->written = json_encode(['name' => 'Call new leads', 'trigger' => 'lead.new', 'is_team' => false, 'checks' => [], 'steps' => [['type' => 'wait', 'n' => 2, 'unit' => 'hours'], ['type' => 'tell', 'to' => 'me', 'words' => 'Call this person']], 'clock' => null], JSON_THROW_ON_ERROR);
    $answer = ($this->say)($this->mia, 'Whenever a new lead comes, wait two hours and then tell me');
    expect(array_column($answer['plans'][0]['lines'], 'value'))->toContain('Wait 2 hours', 'Tell you: Call this person');
    ($this->press)($this->mia, $answer)->assertOk();
    expect(($this->say)($this->mia, 'Which workflows do I have?')['text'])->toBe('You have 2 workflows, 2 on.');
    ($this->press)($this->mia, ($this->say)($this->mia, 'turn off the call new leads workflow'))->assertOk();
    expect(Workflow::query()->where('name', 'Call new leads')->value('is_on'))->toBeFalse();
});

it('uses AI only to choose, and gives it no name or number from us', function (): void {
    ($this->lead)('Ben Buyer');
    $this->written = '{"skill": "leads.note", "said": {"name": "Ben", "words": "has a dog", "price": "1"}}';
    $answer = ($this->say)($this->mia, 'jot down somewhere that Ben owns a dog');
    expect($answer['plans'][0]['title'])->toBe('Write a note')->and($this->facts)->toHaveCount(1)->and($this->facts[0])->not->toContain('Buyer')->not->toContain('example.test')->not->toContain('Bay Road');

    // It cannot choose what this person may not do.
    $this->written = '{"skill": "desk.look", "said": {}}';
    expect(($this->say)($this->mia, 'tell me something about the queue of sre')['plans'])->toBe([]);
});

it('shows visits, homes, money and pages to the role that has them', function (): void {
    expect(($this->say)($this->mia, 'Show my active listings'))->text->toBe('You have 1 listing that is active.')->items->toHaveCount(1);
    expect(($this->say)($this->tom, 'Show my active listings')['text'])->toBe('You have no listings that are active.');
    expect(($this->say)($this->mia, 'Which inspections do I have today?')['text'])->toBe('You have no inspections on Monday 1 February.');
    expect(($this->say)($this->mia, 'How much did I earn?')['text'])->toBe('You can take out $0.00 now.');
    expect(($this->say)($this->mia, 'Do I have new messages?')['text'])->toBe('No messages wait for you.');
    expect(($this->say)($this->mia, 'open my workflows')['steps'][0]['href'])->toBe('/workflows');
    expect(($this->say)($this->mia, 'What can you do?')['points'])->toContain('What tasks are due today?');
    expect(($this->say)($this->mia, 'gibberish qwertz')['next'])->not->toBe([]);

    $this->written = '{"skill": "visits.add", "said": {"home": "Bay Road", "when": "saturday 11am", "minutes": "30"}}';
    $answer = ($this->say)($this->mia, 'open bay road next saturday at eleven');
    expect(array_column($answer['plans'][0]['lines'], 'value'))->toContain('Saturday 6 February, 11:00 am', '30 minutes');
    ($this->press)($this->mia, $answer)->assertOk();
    expect(($this->say)($this->mia, 'Which inspections do I have on Saturday?')['items'])->toHaveCount(1);
});

it('understands how people really type, without AI', function (string $words, string $title, array $values): void {
    ($this->lead)('Ben Buyer');
    $answer = ($this->say)($this->owner, $words);
    expect($answer['plans'])->not->toBe([])->and($answer['plans'][0]['title'])->toBe($title)->and(array_column($answer['plans'][0]['lines'], 'value'))->toContain(...$values);
})->with([
    ['new task order signboard', 'New task', ['Order signboard']],
    ['task: buy flowers', 'New task', ['Buy flowers']],
    ['can you create a task for me to visit bay road at 4pm today', 'New task', ['Visit bay road', 'Today, 4:00 pm']],
    ['please add a note on lead Ben that he wants 4 beds', 'Write a note', ['he wants 4 beds']],
    ['note for Ben Buyer - call back', 'Write a note', ['call back']],
    ['mark Ben as won', 'Move a lead', ['Ben Buyer']],
    ['send a message to Ben: the contract is ready', 'Send to Ben Buyer', ['The contract is ready']],
    ['add an open home at Bay Road on saturday at 11am for 45 minutes', 'Add an open home', ['Saturday 6 February, 11:00 am', '45 minutes']],
]);

it('never deletes, and shows the right page when it does not know', function (): void {
    ($this->lead)('Ben Buyer');
    expect(($this->say)($this->owner, 'delete all my leads'))->plans->toBe([])->text->toStartWith('I never delete');
    expect(Lead::query()->count())->toBe(1);
    expect(array_column(($this->say)($this->owner, 'how do i change my signature')['steps'], 'href'))->toContain('/profile');
    expect(($this->say)($this->owner, 'thanks')['text'])->toBe('You are welcome. What is next?');
    expect(($this->say)($this->owner, 'how is my team doing')['state'])->toBe('found');
});

it('answers every role in its own back office', function (Role $role): void {
    $user = ($this->as)(User::factory()->create(), $role);

    foreach (['What tasks are due today?', 'What can you do?', 'What do I do today?', 'my numbers', 'Which workflows do I have?'] as $words) {
        expect(($this->say)($user, $words)['state'])->toBe('found');
    }

    ($this->press)($user, ($this->say)($user, 'Remind me to look at the results tomorrow'))->assertOk();
    expect(Job::query()->where('for_user_id', $user->id)->count())->toBe(1);
    // The board of leads is not for everyone.
    in_array($role, [Role::Buyer, Role::Seller, Role::Socialiser, Role::Community], true) && expect(($this->say)($user, 'Add a note to Ben: hello')['plans'])->toBe([]);
})->with([[Role::Buyer], [Role::Seller], [Role::Socialiser], [Role::Community], [Role::Agent], [Role::Agency], [Role::BuyersAgent], [Role::Advertiser]]);

it('shows HQ what waits, only in the parts they may open', function (): void {
    $staff = User::factory()->create(['is_staff' => true]);
    $role = collect(app(CurrentRole::class)->all($staff))->firstWhere('role', Role::Admin);
    expect($role)->not->toBeNull();
    $does = app(Hands::class)->hear('What waits for a decision?', new Asker($staff, $role), null);
    expect($does['found']->text)->toBe('Nothing waits for a decision.');
});

it('only answers on the public site, and never does a task there', function (): void {
    $ask = fn (string $words, array $with = []) => $this->postJson('/assistant/ask', ['question' => $words, ...$with])->assertOk()->json();
    // A visitor who pretends to be in the back office is still a visitor.
    expect($ask('Create a task to call Mia tomorrow', ['office' => true])['plans'])->toBe([]);
    $this->postJson('/assistant/do', ['token' => str_repeat('a', 40)])->assertUnauthorized();
    // The same person on the public site.
    $this->actingAs($this->mia);
    expect($ask('Create a task to call Mia tomorrow')['plans'])->toBe([])->and(Job::query()->count())->toBe(0);
});

it('keeps names and notes out of the list that HQ reads', function (): void {
    ($this->lead)('Ben Buyer');
    ($this->say)($this->mia, 'Add a note to Ben: wants a garden');
    expect(DB::table('ai_answers')->latest('id')->first())->question->toStartWith('Back office: Write a note')->question->not->toContain('Ben:')->answer->toBe('Shown to this person only.');
});

it('has every skill in one module only, with words for each field', function (): void {
    $this->actingAs($this->mia)->get('/leads')->assertOk();
    $keys = [];

    foreach (app(ModuleRegistry::class)->all() as $module) {
        foreach ($module->skills() === null ? [] : app($module->skills())->skills(new Asker($this->mia, collect(app(CurrentRole::class)->all($this->mia))->first())) as $one) {
            $keys[] = $one->key;
            expect($one->about)->not->toBe('');
        }
    }

    expect($keys)->toBe(array_unique($keys))->and(count($keys))->toBeGreaterThan(12);
});
