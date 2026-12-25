<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\Contracts\Writer;
use App\Modules\Assistant\Purse;
use App\Modules\Ideas\FindSame;
use App\Modules\Ideas\Idea;
use App\Modules\Ideas\IdeasWork;
use App\Modules\Ideas\OnAccountErased;
use App\Modules\Ideas\Thanks;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Events\RecordedEvent;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('local');
    foreach (['module.ideas', 'ideas.wall', 'site.public', 'assistant.ask', 'module.sharing'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }
    $owner = User::factory()->create();
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $owner->id]);
    app(People::class)->add($owner, Role::Agency, $this->agency, 'active');
    $this->as = function (string $name, Role $role, ?Agency $agency = null): User {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, 'active')->id])->save();

        return $user;
    };
    $this->jo = ($this->as)('Jo Citizen', Role::Buyer);
    $this->mia = ($this->as)('Mia Chen', Role::Agent, $this->agency);
    $this->boss = User::factory()->create(['is_staff' => true, 'name' => 'Bea Boss']);
    $this->tell = function (User $by, string $title = 'Show the tram on the map', array $with = []): Idea {
        $this->actingAs($by)->post('/ideas', ['kind' => 'idea', 'title' => $title, 'words' => 'It would help me to see how far the tram is.', ...$with])->assertRedirect();

        return Idea::query()->latest('id')->firstOrFail();
    };
    // Helps and work decide the level: 2 and 2 is medium, 3 and 1 is high.
    $this->live = function (Idea $idea, string $level = 'medium'): TestResponse {
        $this->actingAs($this->boss)->put("/admin/ideas/{$idea->id}/score", $idea->isIdea() ? ($level === 'high' ? ['helps' => 3, 'work' => 1] : ['helps' => 2, 'work' => 2]) : ['severity' => $level]);

        return $this->actingAs($this->boss)->post("/admin/ideas/{$idea->id}/live", ['message' => 'You made this better for everyone.', 'on' => now('Australia/Melbourne')->toDateString()]);
    };
    $this->sent = fn (User $to, string $words): bool => Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($to->email) && str_contains($mail->letter->subject.implode(' ', $mail->letter->lines), $words))->isNotEmpty();
});

it('lets every role tell us, and shows each person only their own', function (): void {
    ($this->tell)($this->jo, with: ['page' => '/search', 'picture' => UploadedFile::fake()->image('map.png', 600, 400)]);
    ($this->tell)($this->mia, 'Print a flyer');
    $this->actingAs($this->jo)->get('/ideas')->assertInertia(fn ($page) => $page->has('ideas', 1)->where('ideas.0.title', 'Show the tram on the map')->where('ideas.0.step', 'new')->where('ideas.0.picture', true));
    $idea = Idea::query()->oldest('id')->firstOrFail();
    $this->actingAs($this->jo)->get("/ideas/{$idea->id}/picture")->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->actingAs($this->mia)->get("/ideas/{$idea->id}/picture")->assertNotFound();
    expect(Storage::disk('local')->get($idea->picture['path']))->not->toContain('WEBP');
    $this->actingAs($this->jo)->post('/ideas', ['kind' => 'idea', 'title' => '', 'words' => ''])->assertSessionHasErrors(['title', 'words']);
    $this->actingAs($this->jo)->get('/admin/ideas')->assertNotFound();
});

it('moves an idea on, and writes only when there is news', function (): void {
    $idea = ($this->tell)($this->jo);
    $move = fn (array $with) => $this->actingAs($this->boss)->put("/admin/ideas/{$idea->id}/step", $with);
    $move(['step' => 'looking'])->assertRedirect();
    Mail::assertNothingQueued();
    $move(['step' => 'planned', 'answer' => 'We start in March.'])->assertRedirect();
    expect(($this->sent)($this->jo, 'We start in March.'))->toBeTrue();
    $move(['step' => 'notnow'])->assertSessionHasErrors('answer');
    $move(['step' => 'live'])->assertSessionHasErrors('step');
    $this->actingAs($this->jo)->get('/ideas')->assertInertia(fn ($page) => $page->where('ideas.0.label', 'Planned')->where('ideas.0.answer', 'We start in March.'));
});

it('gives the first person the credits and everyone else a thank-you, once', function (): void {
    $first = ($this->tell)($this->jo);
    $second = ($this->tell)($this->mia, 'Trams on the map please');
    ($this->tell)($this->jo, 'Again: the tram');
    foreach ([$second->id, $second->id + 1] as $id) {
        $this->actingAs($this->boss)->post("/admin/ideas/{$id}/same", ['other' => $first->id])->assertRedirect("/admin/ideas/{$first->id}");
    }
    ($this->live)($first)->assertRedirect();
    expect(Thanks::query()->orderBy('id')->get(['user_id', 'credits'])->map(fn (Thanks $one): array => [$one->user_id, $one->credits])->all())->toBe([[$this->jo->id, 25], [$this->mia->id, 0]]);
    expect(Purse::query()->where('user_id', $this->jo->id)->value('extra'))->toBe(25)->and(Idea::query()->where('step', 'live')->count())->toBe(3);
    expect(($this->sent)($this->jo, 'We added 25 AI credits'))->toBeTrue()->and(($this->sent)($this->mia, 'a little earlier'))->toBeTrue()->and(($this->sent)($this->jo, 'The team at Social Real Estate'))->toBeTrue();
    ($this->live)($first)->assertStatus(409);
    expect(Purse::query()->where('user_id', $this->jo->id)->value('extra'))->toBe(25);
});

it('puts the credits of an agent where the agency uses them, and gives people of SRE thanks only', function (): void {
    app(Settings::class)->set('ideas.prize-high', 70, 'test');
    app(Settings::class)->set('ideas.signed-by', 'Wes Thornton', 'test');
    ($this->live)(($this->tell)($this->mia), 'high');
    expect(Purse::query()->where('agency_id', $this->agency->id)->value('extra'))->toBe(70)->and(($this->sent)($this->mia, 'Wes Thornton, Social Real Estate'))->toBeTrue();
    ($this->live)(($this->tell)($this->boss, 'A longer menu'));
    expect(Thanks::query()->where('user_id', $this->boss->id)->value('credits'))->toBe(0);
});

it('asks before a name is on the wall, and takes it off at any time', function (): void {
    ($this->live)(($this->tell)($this->jo, 'Secret name of the idea'));
    $one = Thanks::query()->sole();
    $this->actingAs($this->jo)->get('/alerts')->assertInertia(fn ($page) => $page->where('thanked.id', $one->id)->where('thanked.short', 'Jo C.'));
    $this->get("/thanks/{$one->token}")->assertNotFound();
    $this->actingAs($this->mia)->post("/ideas/thanks/{$one->id}/wall", ['yes' => true])->assertNotFound();
    $this->actingAs($this->jo)->post("/ideas/thanks/{$one->id}/wall", ['yes' => true, 'full' => false])->assertRedirect();
    $this->actingAs($this->jo)->get('/alerts')->assertInertia(fn ($page) => $page->where('thanked', null));
    auth()->logout();
    $wall = $this->get('/thanks')->assertInertia(fn ($page) => $page->has('people', 1)->where('people.0.name', 'Jo C.')->where('people.0.credits', 25));
    expect($wall->getContent())->not->toContain('Secret name')->not->toContain('Citizen')->not->toContain($this->jo->email);
    $this->get("/thanks/{$one->token}")->assertOk()->assertSee('Thank you, Jo C.', false);
    $this->actingAs($this->jo)->postJson('/shares', ['path' => "/thanks/{$one->token}", 'title' => 'Jo C.'])->assertOk();
    $this->actingAs($this->jo)->post("/ideas/thanks/{$one->id}/wall", ['yes' => false])->assertRedirect();
    $this->get("/thanks/{$one->token}")->assertNotFound();
});

it('keeps a security report away from everyone who does not look after the platform', function (): void {
    $idea = ($this->tell)($this->jo, 'I can open the bills of others', ['kind' => 'security']);
    $helper = User::factory()->create(['is_staff' => true, 'staff_areas' => ['ideas', 'support']]);
    $this->actingAs($helper)->get('/admin/ideas')->assertInertia(fn ($page) => $page->has('ideas', 0));
    $this->actingAs($helper)->get("/admin/ideas/{$idea->id}")->assertNotFound();
    $this->actingAs($this->boss)->get("/admin/ideas/{$idea->id}")->assertInertia(fn ($page) => $page->where('idea.isPrivate', true));
    $work = app(IdeasWork::class)->waiting()[0];
    expect($work->title.$work->detail)->not->toContain('bills')->and($work->hours)->toBe(4)->and($work->area->value)->toBe('health');
    $public = ($this->tell)($this->mia);
    $this->actingAs($this->boss)->post("/admin/ideas/{$idea->id}/same", ['other' => $public->id])->assertStatus(409);
    $this->actingAs($this->boss)->put("/admin/ideas/{$idea->id}/step", ['step' => 'planned']);
    expect(($this->sent)($this->jo, 'a security problem'))->toBeTrue()->and(($this->sent)($this->jo, 'bills'))->toBeFalse();
});

it('lets AI suggest the same idea, never decide it, and never read a security report', function (): void {
    $seen = [];
    $this->mock(Writer::class, function ($writer) use (&$seen): void {
        $writer->shouldReceive('isReady')->andReturn(true);
        $writer->shouldReceive('write')->andReturnUsing(function (string $rules, string $facts) use (&$seen): array {
            $seen[] = $facts;

            return ['text' => (string) Idea::query()->min('id'), 'in' => 100, 'out' => 2];
        });
    });
    $first = ($this->tell)($this->jo);
    $second = ($this->tell)($this->mia, 'Public transport beside each home');
    $hidden = ($this->tell)($this->mia, 'Hole in the door', ['kind' => 'security']);
    foreach ([$first, $second, $hidden] as $one) {
        app(FindSame::class)->handle(new RecordedEvent(['name' => 'idea.came', 'payload' => ['idea_id' => $one->id]]));
    }
    expect($second->refresh()->like_id)->toBe($first->id)->and($second->first_id)->toBeNull()->and($hidden->refresh()->like_id)->toBeNull()->and(implode($seen))->not->toContain('Hole in the door');
    $this->actingAs($this->boss)->get("/admin/ideas/{$second->id}")->assertInertia(fn ($page) => $page->where('close.0.id', $first->id)->where('close.0.byAi', true));
});

it('lets someone give their own credits to an agent, and never more than they have', function (): void {
    ($this->live)(($this->tell)($this->jo));
    $give = fn (array $with) => $this->actingAs($this->jo)->post('/ideas/give', ['kind' => 'agent', 'id' => $this->mia->id, 'name' => 'Mia Chen', 'credits' => 10, ...$with]);
    expect($this->actingAs($this->jo)->getJson('/ideas/friends?q=mia')->json('friends.0'))->toMatchArray(['id' => $this->mia->id, 'detail' => 'Bay Realty']);
    $give(['credits' => 26])->assertSessionHasErrors('credits');
    $give(['id' => $this->jo->id])->assertSessionHasErrors('id');
    $give(['kind' => 'group', 'name' => 'Nobody'])->assertSessionHasErrors('id');
    $give([])->assertSessionHasNoErrors();
    expect(Purse::query()->where('user_id', $this->jo->id)->value('extra'))->toBe(15)->and(Purse::query()->where('agency_id', $this->agency->id)->value('extra'))->toBe(10);
    expect((int) DB::table('ai_uses')->sum('extra'))->toBe(25);
});

it('answers "I found a bug" with the right page', function (): void {
    expect($this->actingAs($this->jo)->postJson('/assistant/ask', ['question' => 'I found a bug'])->json('steps.0.href'))->toBe('/ideas');
});

it('forgets who it was when an account is erased', function (): void {
    ($this->live)(($this->tell)($this->jo, with: ['picture' => UploadedFile::fake()->image('a.png', 300, 300)]));
    app(OnAccountErased::class)->handle(new RecordedEvent(['name' => 'account.erased', 'payload' => ['user_id' => $this->jo->id]]));
    expect(Thanks::query()->count())->toBe(0)->and(Idea::query()->sole()->user_id)->toBeNull()->and(Storage::disk('local')->allFiles('ideas'))->toBe([]);
});
