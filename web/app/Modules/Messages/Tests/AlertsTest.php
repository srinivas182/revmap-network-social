<?php

declare(strict_types=1);

namespace App\Modules\Messages\Tests;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Messages\LetterMail;
use App\Modules\Messages\Library;
use App\Modules\Messages\MessagesModule;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
    $this->user = User::factory()->create(['email' => 'sam@example.test']);
    $this->tell = fn (string $key, AlertKind $kind = AlertKind::Lead, int $wait = 0) => app(Notifier::class)->tell($this->user, new Alert($kind, $key, 'News', 'Words', '/leads', wait: $wait));
    $this->mails = fn (): int => Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('sam@example.test'))->count();
});

it('tells the same news once', function (): void {
    ($this->tell)('lead.1.1');
    ($this->tell)('lead.1.1');
    ($this->tell)('lead.1.2');
    expect(($this->mails)())->toBe(2);
    $id = (int) DB::table('alerts')->where('key', 'lead.1.1')->value('id');
    $this->actingAs($this->user)->get("/alerts/{$id}")->assertRedirect('/leads');
    $this->getJson('/alerts/count')->assertJson(['alerts' => 1]);
    $this->actingAs(User::factory()->create())->get("/alerts/{$id}")->assertNotFound();
    $this->actingAs($this->user)->post('/alerts/read');
    $this->getJson('/alerts/count')->assertJson(['alerts' => 0]);
});

it('puts everything that waited into one email', function (): void {
    foreach (['chat.1.0', 'chat.2.0', 'chat.3.0'] as $key) {
        ($this->tell)($key, AlertKind::Chat, 10);
    }
    app(Notifier::class)->seen($this->user->id, 'chat.1.');
    $this->travel(11)->minutes();
    $this->artisan('alerts:release');
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->letter->title === '2 things for you' && count($mail->letter->items) === 2);
    expect(($this->mails)())->toBe(1);
});

it('keeps one line for one conversation, also after it was marked as read', function (): void {
    ($this->tell)('chat.1.5', AlertKind::Chat);
    $this->actingAs($this->user)->post('/alerts/read');
    ($this->tell)('chat.1.5', AlertKind::Chat);
    ($this->tell)('chat.12.5', AlertKind::Chat);
    expect(DB::table('alerts')->whereNull('read_at')->orderBy('id')->pluck('key')->all())->toBe(['chat.1.5', 'chat.12.5'])->and(DB::table('alerts')->count())->toBe(2);
});

it('lets each person listen to their own line only', function (): void {
    config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's']);
    app()->forgetInstance(BroadcastManager::class);
    Broadcast::purge('reverb');
    app(MessagesModule::class)->boot();
    $ask = fn (int $id) => $this->actingAs($this->user)->postJson('/broadcasting/auth', ['channel_name' => "private-person.{$id}", 'socket_id' => '1.1']);
    $ask($this->user->id)->assertOk()->assertJsonStructure(['auth']);
    $ask($this->user->id + 1)->assertForbidden();
    $this->get('/alerts')->assertInertia(fn ($page) => $page->where('myNews.line.key', 'k')->where('myNews.me', $this->user->id));
});

it('shows every kind of email to SRE, and sends a test only to the person who asks', function (): void {
    $this->actingAs($this->user)->get('/admin/emails')->assertNotFound();
    $admin = User::factory()->create(['is_staff' => true]);
    $this->actingAs($admin)->get('/admin/emails')->assertInertia(fn ($page) => $page->has('letters', count(Library::all())));
    foreach (array_keys(Library::all()) as $key) {
        $this->get("/admin/emails/{$key}")->assertOk()->assertSee('Social Real Estate');
    }
    config(['mail.server_mailer' => 'array']);
    $this->post('/admin/emails/test', ['key' => 'adverts.news']);
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($admin->email));
    // The plain text of an email is words, not code.
    expect((new LetterMail(new Letter('s', "Raj's Removals", 'Sam', [])))->render())->toContain('Raj')
        ->and((string) view('mail.letter-text', ['letter' => new Letter('s', "Raj's Removals", 'Sam', []), 'blocks' => null, 'address' => 'x', 'support' => null, 'company' => 'y'])->render())->toContain("Raj's Removals");
});

it('knows who may listen also when the routes are ready made', function (): void {
    // A server caches its routes, and then no file with routes is read.
    expect(Broadcast::getChannels()->keys()->all())->toContain('person.{id}');
    expect((string) file_get_contents(base_path('app/Modules/Messages/routes.php')))->not->toContain('Broadcast::channel(');
});
