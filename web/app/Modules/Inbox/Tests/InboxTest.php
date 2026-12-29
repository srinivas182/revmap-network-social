<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Tests;

use App\Models\User;
use App\Modules\Assistant\Contracts\Writer;
use App\Modules\Inbox\HelpArticle;
use App\Modules\Inbox\Inbound;
use App\Modules\Inbox\MessageFile;
use App\Modules\Inbox\SavedReply;
use App\Modules\Inbox\Thread;
use App\Modules\Integrations\Integration;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\Messages\LetterMail;
use App\Modules\Messages\SendText;
use App\Modules\People\Agency;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 00:30', 'UTC'));
    Mail::fake();
    Storage::fake('local');
    foreach (['leads.on', 'site.public', 'inbox.on', 'support.on'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }
    $this->as = function (User $user, Role $role, ?Agency $agency = null, ?array $permissions = null): User {
        $membership = app(People::class)->add($user, $role, $agency, 'active');
        $permissions === null || $membership->update(['permissions' => $permissions]);
        $user->forceFill(['last_role' => (string) $membership->id])->save();

        return $user;
    };
    $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    ($this->as)($this->owner, Role::Agency, $this->agency);
    $this->mia = ($this->as)(User::factory()->create(['name' => 'Mia Chen']), Role::Agent, $this->agency);
    $this->tom = ($this->as)(User::factory()->create(['name' => 'Tom Reed']), Role::Agent, $this->agency);
    $this->ben = ($this->as)(User::factory()->create(['name' => 'Ben Buyer', 'email' => 'ben@example.test']), Role::Buyer);
    $this->home = Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->mia->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000, 'beds' => 3, 'baths' => 1]);
    $this->ask = fn (array $with = []) => $this->postJson("/ask/home/{$this->home->id}", ['name' => 'Ben Buyer', 'email' => 'ben@example.test', 'message' => 'Is the shed included?', 'wants' => ['price'], 'agree' => true, 'agreement' => $this->getJson("/ask/home/{$this->home->id}")->json('agreement'), ...$with]);
    // A conversation between Ben and Mia.
    $this->talk = function (): Thread {
        $this->actingAs($this->ben);
        ($this->ask)()->assertOk();

        return Thread::query()->latest('id')->firstOrFail();
    };
    $this->say = fn (User $user, Thread $thread, string $words, array $more = []) => $this->actingAs($user)->postJson("/messages/{$thread->id}", ['words' => $words, 'key' => Str::uuid()->toString(), ...$more]);
    $this->mails = fn (string $to): int => Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($to))->count();
});

it('turns a question into a conversation that only the right people can open', function (): void {
    $thread = ($this->talk)();
    expect(($this->ask)()->json('talk'))->toBe($thread->id)->and(Thread::query()->count())->toBe(1);
    $this->actingAs($this->mia)->get("/messages/{$thread->id}")->assertInertia(fn ($page) => $page->component('inbox/index')->where('thread.name', 'Ben Buyer')->where('thread.side', 'agent')->where('thread.lead', "/leads/{$thread->lead_id}")->where('thread.messages.0.words', "Is the shed included?\n\nI would like: Price guide.")->has('replies', 3)->where('replies.1.words', fn (string $words): bool => str_contains($words, '$640,000')));
    $this->actingAs($this->tom)->get("/messages/{$thread->id}")->assertNotFound();
    $this->postJson("/messages/{$thread->id}", ['words' => 'Hello', 'key' => 'abcdefgh'])->assertNotFound();
    $this->getJson("/messages/{$thread->id}/news")->assertNotFound();
    // The owner of the agency reads along, and is not named as the agent until they write.
    $this->actingAs($this->owner)->get('/messages')->assertInertia(fn ($page) => $page->has('threads', 0));
    $this->get('/enquiries/chats')->assertInertia(fn ($page) => $page->has('threads', 1)->where('area', 'enquiries')->where('threads.0.with', 'Mia Chen'));
    ($this->say)($this->owner, $thread, 'I can help too.')->assertOk();
    $this->actingAs($this->ben)->get("/messages/{$thread->id}")->assertInertia(fn ($page) => $page->where('thread.side', 'asker')->has('thread.messages', 3)->where('thread.messages.2.who', 'Olivia Owner')->where('thread.lead', null));
    $other = User::factory()->create();
    ($this->as)($other, Role::Agency, Agency::query()->create(['name' => 'Hill Homes', 'owner_id' => $other->id]));
    $this->actingAs($other)->get("/messages/{$thread->id}")->assertNotFound();
    $this->actingAs(User::factory()->create(['is_staff' => true]))->get("/messages/{$thread->id}")->assertNotFound();
});

it('counts an answer on the lead, and keeps a second try from being a second message', function (): void {
    $thread = ($this->talk)();
    $lead = Lead::query()->sole();
    expect($lead->answered_at)->toBeNull();
    ($this->say)($this->mia, $thread, 'Yes, it stays.', ['key' => 'one-and-only'])->assertOk()->assertJsonPath('messages.0.isMine', true);
    ($this->say)($this->mia, $thread, 'Yes, it stays.', ['key' => 'one-and-only'])->assertOk();
    ($this->say)($this->mia, $thread, 'Come and see it.')->assertOk();
    expect($lead->refresh()->answered_at)->not->toBeNull()->and($thread->messages()->where('side', 'agent')->count())->toBe(2)->and($thread->refresh()->waits_since)->toBeNull()->and($thread->first_answer)->toBe(0);
    expect(DB::table('lead_events')->where(['lead_id' => $lead->id, 'kind' => 'chat'])->count())->toBe(1);
    // The page of the lead writes into the same conversation.
    $this->post("/leads/{$lead->id}/email", ['subject' => 'x', 'words' => 'From the lead page.'])->assertRedirect("/messages/{$thread->id}");
    expect($thread->messages()->count())->toBe(4);
});

it('tells each person once, and only when they did not look', function (): void {
    $thread = ($this->talk)();
    $before = ($this->mails)('ben@example.test');
    // The agent heard of the lead at once. The same question is not a second alert.
    expect(DB::table('alerts')->where('user_id', $this->mia->id)->pluck('kind')->all())->toBe(['lead']);
    ($this->say)($this->mia, $thread, 'One.');
    ($this->say)($this->mia, $thread, 'Two.');
    expect(DB::table('alerts')->where('user_id', $this->ben->id)->count())->toBe(1)->and(($this->mails)('ben@example.test'))->toBe($before);
    $this->travel(11)->minutes();
    $this->artisan('alerts:release');
    $this->artisan('alerts:release');
    expect(($this->mails)('ben@example.test'))->toBe($before + 1);
    // Reading clears the bell. The next message is news again, and nobody gets an email who has read it.
    $this->actingAs($this->ben)->get("/messages/{$thread->id}")->assertInertia(fn ($page) => $page->where('myNews.alerts', 0));
    ($this->say)($this->mia, $thread, 'Three.');
    $this->actingAs($this->ben)->getJson('/alerts/count')->assertJson(['alerts' => 1, 'chats' => 1]);
    $this->getJson("/messages/{$thread->id}/news?after=0&look=1")->assertOk();
    $this->travel(11)->minutes();
    $this->artisan('alerts:release');
    expect(($this->mails)('ben@example.test'))->toBe($before + 1);
    // The agent sees that it was read.
    $this->actingAs($this->mia)->getJson("/messages/{$thread->id}/news?after=0")->assertJson(['seenTo' => $thread->refresh()->last_id]);
});

it('follows what a person chose, and keeps quiet at night', function (): void {
    Integration::query()->create(['service' => 'twilio', 'credentials' => ['account_sid' => 'AC1', 'auth_token' => 'x', 'from' => '+61400000000'], 'is_on' => true]);
    Queue::fake([SendText::class]);
    app(Features::class)->change('messages.texts', Audience::Everyone, 'test');
    $this->ben->forceFill(['phone' => '+61400111222', 'phone_verified_at' => now()])->save();
    $all = array_fill_keys(['chat', 'support'], true);
    $this->actingAs($this->ben)->put('/alerts/choices', ['email' => ['chat' => false], 'text' => $all, 'quiet_from' => '21:00', 'quiet_to' => '07:00', 'quiet_emails' => true, 'zone' => 'Australia/Perth'])->assertSessionHasNoErrors();
    $this->get('/alerts')->assertInertia(fn ($page) => $page->has('kinds', 3)->where('kinds.0.email', false)->where('kinds.0.text', true)->where('kinds.2.email', true));
    $thread = ($this->talk)();
    $before = ($this->mails)('ben@example.test');
    // 22:10 in Perth.
    $this->travelTo(CarbonImmutable::parse('2027-02-01 14:10', 'UTC'));
    ($this->say)($this->mia, $thread, 'Late news.');
    $this->travelTo(CarbonImmutable::parse('2027-02-01 22:59', 'UTC'));
    $this->artisan('alerts:release');
    Queue::assertNothingPushed();
    // 07:00 in Perth.
    $this->travelTo(CarbonImmutable::parse('2027-02-01 23:00', 'UTC'));
    $this->artisan('alerts:release');
    Queue::assertPushed(SendText::class, 1);
    expect(($this->mails)('ben@example.test'))->toBe($before);
    $this->put('/alerts/choices', ['email' => ['money' => false], 'text' => $all, 'quiet_from' => '21:00', 'quiet_to' => '07:00', 'quiet_emails' => true, 'zone' => 'Mars'])->assertSessionHasErrors(['email', 'zone']);
});

it('lets someone without an account answer on a private page and by email', function (): void {
    ($this->ask)(['email' => 'guest@example.test', 'name' => 'Gina Guest'])->assertOk()->assertJson(['talk' => null]);
    $thread = Thread::query()->sole();
    expect($thread->guest_email)->toBe('guest@example.test');
    app(Settings::class)->set('inbox.reply-domain', 'reply.example.test', 'test');
    ($this->say)($this->mia, $thread, "Yes, it stays.\n\nWould you like to see it?");
    ($this->say)($this->mia, $thread, 'Saturday at 10?');
    $this->travel(2)->minutes();
    $this->artisan('inbox:rounds');
    $this->artisan('inbox:rounds');
    $address = Inbound::address($thread);
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('guest@example.test') && $mail->letter->link === $thread->guestLink() && $mail->letter->replyTo === $address && $mail->letter->lines === ['Yes, it stays.', 'Would you like to see it?', 'Saturday at 10?']);
    expect(($this->mails)('guest@example.test'))->toBe(2);

    auth()->logout();
    $path = (string) parse_url($thread->guestLink(), PHP_URL_PATH);
    $this->get($path)->assertInertia(fn ($page) => $page->component('inbox/guest')->where('thread.name', 'Mia Chen')->has('thread.messages', 3)->where('thread.messages.0.isOurs', true));
    $this->get("/talk/{$thread->id}/".str_repeat('0', 32))->assertNotFound();
    $this->postJson($path, ['words' => 'Saturday suits me.', 'key' => 'guest-key-1'])->assertOk();

    $mail = ['MessageId' => '<1@x>', 'Recipients' => [['Address' => $address]], 'ExtractedMarkdownMessage' => "Can I bring my mum?\n\nOn Mon, 1 Feb 2027 Mia Chen wrote:\n> Yes"];
    $hook = '/hooks/email/'.Inbound::key();
    $this->postJson($hook, ['items' => [$mail]])->assertOk();
    $this->postJson($hook, ['items' => [$mail]])->assertOk();
    $this->postJson($hook, ['items' => [[...$mail, 'MessageId' => '<2@x>', 'Headers' => ['Auto-Submitted' => 'auto-replied']], [...$mail, 'MessageId' => '<3@x>', 'Recipients' => [['Address' => "r-{$thread->id}-".str_repeat('0', 32).'@reply.example.test']]]]])->assertOk();
    $this->postJson('/hooks/email/'.str_repeat('0', 40), ['items' => [$mail]])->assertNotFound();
    expect($thread->messages()->where('side', 'asker')->pluck('words')->all())->toBe(["Is the shed included?\n\nI would like: Price guide.", 'Saturday suits me.', 'Can I bring my mum?'])->and($thread->refresh()->waits_since)->not->toBeNull();

    // Later they join with the same email, and it is all there.
    $gina = ($this->as)(User::factory()->create(['email' => 'guest@example.test', 'email_verified_at' => null]), Role::Buyer);
    $this->actingAs($gina)->get('/messages')->assertInertia(fn ($page) => $page->has('threads', 0));
    $gina->forceFill(['email_verified_at' => now()])->save();
    $this->get('/enquiries/chats')->assertInertia(fn ($page) => $page->has('threads', 1));
    $this->get($path)->assertRedirect("/messages/{$thread->id}");
});

it('keeps files private, clean and small in kind', function (): void {
    $thread = ($this->talk)();
    ($this->say)($this->ben, $thread, '', ['words' => null, 'files' => [UploadedFile::fake()->image('my kitchen.jpg', 2400, 1200), UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\n%%EOF")]])->assertOk()->assertJsonPath('messages.0.files.0.name', 'my kitchen.webp');
    $files = MessageFile::query()->orderBy('id')->get();
    expect(Storage::disk('local')->get($files[0]->path))->not->toContain('WEBP')->and($files[0]->mime)->toBe('image/webp');
    $answer = $this->actingAs($this->mia)->get("/messages/files/{$files[0]->id}")->assertOk();
    expect(getimagesizefromstring($answer->getContent())[0])->toBe(1800);
    $this->get("/messages/files/{$files[1]->id}")->assertOk()->assertHeader('Content-Disposition', 'attachment; filename=contract.pdf');
    $this->actingAs($this->tom)->get("/messages/files/{$files[0]->id}")->assertNotFound();
    $this->actingAs(User::factory()->create(['is_staff' => true]))->get("/messages/files/{$files[0]->id}")->assertNotFound();
    foreach ([UploadedFile::fake()->createWithContent('page.html', '<script>1</script>'), UploadedFile::fake()->createWithContent('photo.jpg', 'not a photo'), UploadedFile::fake()->create('big.pdf', 11000, 'application/pdf')] as $bad) {
        ($this->say)($this->ben, $thread, 'x', ['files' => [$bad]])->assertStatus(422);
    }
    ($this->say)($this->ben, $thread, '', ['words' => null])->assertJsonValidationErrors('words');
});

it('shows a home that is linked, and warns about bank details', function (): void {
    $thread = ($this->talk)();
    ($this->say)($this->mia, $thread, 'Look at '.url("/property/1-bay-road-{$this->home->id}"))->assertJsonPath('messages.0.home.id', $this->home->id);
    ($this->say)($this->mia, $thread, 'Our BSB is 063-000 and account number 12345678');
    ($this->say)($this->mia, $thread, 'The price guide is $640,000 to $700,000, on 600 m2.');
    $said = $this->actingAs($this->ben)->getJson("/messages/{$thread->id}/news")->json('messages');
    expect(array_column($said, 'warn'))->toBe([false, false, true, false]);
    $this->actingAs($this->mia)->getJson("/messages/{$thread->id}/news")->assertJsonPath('messages.2.warn', false);
});

it('blocks both ways, and only the one who blocked can undo it', function (): void {
    $thread = ($this->talk)();
    $this->actingAs($this->ben)->put("/messages/{$thread->id}/block", ['on' => true])->assertSessionHasNoErrors();
    ($this->say)($this->mia, $thread, 'Hello?')->assertStatus(422);
    ($this->say)($this->ben, $thread, 'Hello?')->assertStatus(422);
    $this->actingAs($this->mia)->put("/messages/{$thread->id}/block", ['on' => false]);
    ($this->say)($this->mia, $thread, 'Hello?')->assertStatus(422);
    // A new question gets the usual answer, and goes nowhere.
    $this->actingAs($this->ben);
    ($this->ask)()->assertOk()->assertJson(['ok' => true, 'talk' => null]);
    expect($thread->messages()->count())->toBe(1);
    $this->put("/messages/{$thread->id}/block", ['on' => false]);
    ($this->say)($this->mia, $thread, 'Hello again.')->assertOk();
});

it('gives SRE only the message that was reported, and acts on it', function (): void {
    $thread = ($this->talk)();
    foreach (['One', 'Two', 'Three', 'Pay me in gift cards'] as $words) {
        ($this->say)($this->mia, $thread, $words);
    }
    $bad = $thread->messages()->latest('id')->firstOrFail();
    $this->actingAs($this->mia)->post("/messages/{$thread->id}/report", ['message' => $bad->id, 'why' => 'scam'])->assertNotFound();
    $this->actingAs($this->ben)->post("/messages/{$thread->id}/report", ['message' => $bad->id, 'why' => 'scam', 'words' => 'This looks wrong'])->assertSessionHasNoErrors();
    $this->post("/messages/{$thread->id}/report", ['message' => $bad->id, 'why' => 'scam']);
    $admin = User::factory()->create(['is_staff' => true]);
    $this->actingAs($admin)->get('/admin/support/reports')->assertInertia(fn ($page) => $page->has('reports', 1)->has('reports.0.messages', 3)->where('reports.0.messages.2.words', 'Pay me in gift cards')->where('reports.0.writer', 'Mia Chen'));
    $report = (int) DB::table('thread_reports')->value('id');
    $this->put("/admin/support/reports/{$report}", ['decision' => 'stopped'])->assertSessionHasNoErrors();
    ($this->say)($this->mia, $thread, 'Hi')->assertStatus(422);
    $this->actingAs($this->ben)->getJson("/messages/{$thread->id}/news")->assertJsonPath('messages.4.isGone', true)->assertJsonPath('messages.4.words', null);
    $this->actingAs(User::factory()->create(['is_staff' => true, 'staff_areas' => ['people']]))->get('/admin/support/reports')->assertForbidden();
});

it('answers a request for help with everything beside it', function (): void {
    $this->actingAs($this->ben)->post('/help/ask', ['topic' => 'safety', 'title' => 'Someone sent me new bank details', 'words' => 'My number is 0400 111 222. What now?'])->assertRedirect();
    $thread = Thread::query()->where('kind', 'support')->sole();
    expect($thread->due_at?->toIso8601String())->toBe(now()->addHours(2)->toIso8601String());
    $this->get("/messages/{$thread->id}")->assertInertia(fn ($page) => $page->where('thread.kind', 'support')->where('thread.name', 'SRE Support'));
    $admin = User::factory()->create(['name' => 'Ana Admin', 'is_staff' => true]);
    $this->actingAs($admin)->get('/admin/support')->assertInertia(fn ($page) => $page->has('tickets', 1)->where('numbers.waiting', 1)->where('numbers.late', 0));
    $this->get("/admin/support/{$thread->id}")->assertInertia(fn ($page) => $page->where('person.email', 'ben@example.test')->where('person.roles.0.label', 'Member')->where('articles.0.title', 'Spot a payment trick'));
    $this->postJson("/admin/support/{$thread->id}", ['words' => 'Check his history', 'key' => 'note-key-1', 'note' => true])->assertOk();
    $this->postJson("/admin/support/{$thread->id}", ['words' => 'Do not pay. Call the agent.', 'key' => 'answer-key-1'])->assertOk();
    expect($thread->refresh()->only(['staff_id', 'waits_since', 'due_at']))->toBe(['staff_id' => $admin->id, 'waits_since' => null, 'due_at' => null]);
    // The note stays inside.
    $said = $this->actingAs($this->ben)->getJson("/messages/{$thread->id}/news")->json('messages');
    expect(array_column($said, 'who'))->toBe(['Ben Buyer', 'Ana from SRE']);
    $this->actingAs($admin)->put("/admin/support/{$thread->id}", ['done' => true]);
    expect(DB::table('alerts')->where('user_id', $this->ben->id)->where('title', 'Your question is marked as done')->count())->toBe(1);
    $this->actingAs($this->ben)->put("/messages/{$thread->id}/done", ['done' => true, 'helped' => false]);
    expect($thread->refresh()->closed_at)->toBeNull()->and($thread->helped)->toBeFalse()->and($thread->due_at)->not->toBeNull();
    $this->actingAs($this->tom)->get("/messages/{$thread->id}")->assertNotFound();
    $this->get("/admin/support/{$thread->id}")->assertNotFound();
});

it('finds help pages, and only SRE changes them', function (): void {
    $this->getJson('/help/find?q=I did not get my code')->assertJsonPath('articles.0.slug', 'join-and-sign-in');
    $this->get('/help')->assertInertia(fn ($page) => $page->has('articles', HelpArticle::query()->count()));
    $this->get('/help?q=refund')->assertInertia(fn ($page) => $page->where('articles.0.slug', 'packages-bills-and-refunds'));
    $this->get('/help/spot-a-payment-trick')->assertOk();
    $this->postJson('/help/spot-a-payment-trick/vote', ['good' => true]);
    $this->postJson('/help/spot-a-payment-trick/vote', ['good' => true]);
    expect(HelpArticle::query()->where('slug', 'spot-a-payment-trick')->value('yes'))->toBe(1);
    $new = ['title' => 'Sell alone', 'topic' => 'other', 'body' => 'Words about it. <script>alert(1)</script>', 'is_public' => false];
    $this->actingAs($this->ben)->post('/admin/help', $new)->assertNotFound();
    $this->actingAs(User::factory()->create(['is_staff' => true]))->post('/admin/help', $new)->assertSessionHasNoErrors();
    $this->get('/help/sell-alone')->assertNotFound();
    expect(HelpArticle::html($new['body']))->not->toContain('<script');
    $this->post('/help/ask', ['topic' => 'start', 'title' => 'x', 'words' => 'y', 'company_url' => 'z'])->assertSessionHasNoErrors();
    expect(Thread::query()->count())->toBe(0);
    app(Features::class)->change('support.on', Audience::Off, 'test');
    $this->get('/help')->assertNotFound();
});

it('keeps saved replies of an agency with the people who run it', function (): void {
    $new = ['title' => 'Parking', 'words' => 'Hi {first_name}, there is parking at {home}. {next_open}', 'shared' => true];
    $this->actingAs($this->owner)->post('/messages/replies', $new)->assertSessionHasNoErrors();
    $this->post('/messages/replies', [...$new, 'words' => '{birthday}'])->assertSessionHasErrors('words');
    $shared = SavedReply::query()->sole();
    $thread = ($this->talk)();
    $this->actingAs($this->mia)->get("/messages/{$thread->id}")->assertInertia(fn ($page) => $page->has('replies', 1)->where('replies.0.words', 'Hi Ben, there is parking at 1 Bay Road, Geelong VIC 3220. [next open home]'));
    $this->put("/messages/replies/{$shared->id}", $new)->assertForbidden();
    $this->post('/messages/replies', $new);
    expect(SavedReply::query()->latest('id')->first()?->only(['user_id', 'agency_id']))->toBe(['user_id' => $this->mia->id, 'agency_id' => null]);
    ($this->say)($this->mia, $thread, 'Hi', ['reply' => $shared->id]);
    expect($shared->refresh()->used)->toBe(1);
    $this->actingAs($this->ben)->get('/messages/replies')->assertNotFound();
});

it('gives the conversations of someone who leaves to who takes over', function (): void {
    $thread = ($this->talk)();
    $lead = Lead::query()->sole();
    $this->actingAs($this->owner)->put("/leads/{$lead->id}/agent", ['agent' => $this->tom->id]);
    $this->actingAs($this->mia)->get("/messages/{$thread->id}")->assertNotFound();
    $this->actingAs($this->tom)->get("/messages/{$thread->id}")->assertOk();
    app(People::class)->setStatus(Membership::query()->where('user_id', $this->tom->id)->sole(), 'ended', 'test');
    $this->get("/messages/{$thread->id}")->assertNotFound();
    expect(isset($thread->people()[$this->owner->id]))->toBeTrue();
});

it('needs the right to answer messages', function (): void {
    $sam = ($this->as)(User::factory()->create(), Role::Staff, $this->agency, ['listings']);
    $thread = ($this->talk)();
    $this->actingAs($sam)->get("/messages/{$thread->id}")->assertNotFound();
    $this->get('/messages')->assertInertia(fn ($page) => $page->has('threads', 0));
});

it('forgets old conversations with their files', function (): void {
    $thread = ($this->talk)();
    ($this->say)($this->ben, $thread, 'Here', ['files' => [UploadedFile::fake()->image('a.png', 50, 50)]]);
    $path = MessageFile::query()->sole()->path;
    $this->travel(25)->months();
    $this->artisan('inbox:forget');
    expect(Thread::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing($path);
});

it('drafts an answer without names or numbers', function (): void {
    app(Features::class)->change('assistant.tools', Audience::Everyone, 'test');
    $this->mock(Writer::class, fn ($mock) => $mock->shouldReceive('isReady')->andReturn(true)->shouldReceive('write')->andReturnUsing(function (string $rules, string $facts): array {
        $this->seen = $facts;

        return ['text' => 'It stays. Would you like to see it?', 'in' => 10, 'out' => 10];
    }));
    $thread = ($this->talk)();
    ($this->say)($this->ben, $thread, 'Call me on 0400 111 222 or ben@example.test');
    $this->actingAs($this->mia)->postJson("/messages/{$thread->id}/draft")->assertJson(['text' => 'It stays. Would you like to see it?']);
    expect($this->seen)->toContain('$640,000', 'Is the shed included?')->not->toContain('0400 111 222')->not->toContain('ben@example.test');
    $this->actingAs($this->ben)->postJson("/messages/{$thread->id}/draft")->assertNotFound();
});
