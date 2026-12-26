<?php

declare(strict_types=1);

namespace App\Modules\Messages\Tests;

use App\Models\User;
use App\Modules\Messages\Blocks;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Drafts;
use App\Modules\Messages\Edition;
use App\Modules\Messages\Editions;
use App\Modules\Messages\LetterMail;
use App\Modules\Messages\Library;
use App\Modules\Messages\Starts;
use App\Modules\People\Contracts\Memberships;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    Editions::forget();
    $this->admin = User::factory()->create(['is_staff' => true]);
    $this->lead = new Letter('New lead: Ben', 'Ben is waiting', 'Mia', ['12 Example Street'], button: 'Open the lead', link: url('/leads/1'), key: 'leads.new');
    $this->body = ['subject' => '{first}, {subject}', 'blocks' => [['type' => 'heading', 'text' => 'Be quick'], ['type' => 'text', 'text' => 'Hi {first}, **now** [help](/help) <script>alert(1)</script>'], ['type' => 'details', 'label' => 'Answer now']]];
});

it('names every email of the platform, and knows each name', function (): void {
    $found = [];

    foreach (File::allFiles(app_path('Modules')) as $file) {
        $code = $file->getContents();

        if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), 'Tests') || $file->getFilename() === 'Library.php' || ! str_contains($code, 'new Letter(')) {
            continue;
        }

        preg_match_all("/\\bkey: '([a-z]+\\.[a-z-]+)'/", $code, $keys);
        $found = [...$found, ...$keys[1]];
    }

    expect(array_diff(array_unique($found), array_keys(Library::all())))->toBe([])->and(array_diff(array_keys(Library::all()), $found))->toBe([]);
});

it('sends an email in the words of HQ, and keeps what happened in it', function (): void {
    $this->actingAs($this->admin)->put('/admin/emails/leads.new', $this->body)->assertSessionHasNoErrors();
    $mail = new LetterMail($this->lead);
    $html = $mail->render();
    expect($mail->envelope()->subject)->toBe('Mia, New lead: Ben')->and($html)->toContain('Be quick', 'Hi Mia, <strong>now</strong>', 'href="'.url('/help').'"', '12 Example Street', 'Answer now', '&lt;script&gt;')->not->toContain('<script>', 'Ben is waiting', 'Open the lead');
    // Another email keeps the usual words.
    expect((new LetterMail(new Letter('s', 'Usual title', 'Mia', ['x'], key: 'leads.late')))->render())->toContain('Usual title');
    $this->put('/admin/emails/leads.new', [...$this->body, 'subject' => 'Second'])->assertSessionHasNoErrors();
    expect((new LetterMail($this->lead))->envelope()->subject)->toBe('Second');
    $this->post('/admin/emails/leads.new/back');
    expect((new LetterMail($this->lead))->envelope()->subject)->toBe('Mia, New lead: Ben');
    $this->delete('/admin/emails/leads.new');
    expect((new LetterMail($this->lead))->envelope()->subject)->toBe('New lead: Ben')->and((new LetterMail($this->lead))->render())->toContain('Ben is waiting');
});

it('never loses the code or the news, and refuses a bad link', function (): void {
    $this->actingAs($this->admin);
    $put = fn (array $blocks, string $key = 'access.code') => $this->put("/admin/emails/{$key}", ['subject' => 'Hello', 'blocks' => $blocks]);
    $put([['type' => 'text', 'text' => 'No code here']])->assertSessionHasErrors('blocks');
    $put([['type' => 'details'], ['type' => 'details']])->assertSessionHasErrors('blocks');
    $put([['type' => 'details'], ['type' => 'button', 'label' => 'Go', 'link' => 'javascript:alert(1)']])->assertSessionHasErrors('blocks.1.link');
    $put([['type' => 'details'], ['type' => 'button', 'label' => 'Go', 'link' => '//bad.test']])->assertSessionHasErrors('blocks.1.link');
    $put([['type' => 'details'], ['type' => 'picture', 'src' => 'https://bad.test/x.jpg']])->assertSessionHasErrors('blocks.1.src');
    $put([['type' => 'details'], ['type' => 'heading', 'text' => ' ']])->assertSessionHasErrors('blocks.1.text');
    $put([['type' => 'details']], 'no.such')->assertNotFound();
    expect(Edition::query()->count())->toBe(0);
    $put([['type' => 'details'], ['type' => 'line', 'evil' => 'x']])->assertSessionHasNoErrors();
    expect(Edition::query()->sole()->blocks)->toBe([['type' => 'details'], ['type' => 'line']]);
});

it('is only for HQ', function (): void {
    $this->actingAs(User::factory()->create());
    $this->get('/admin/emails/leads.new/edit')->assertNotFound();
    $this->put('/admin/emails/leads.new', $this->body)->assertNotFound();
    $this->post('/admin/emails/preview', ['key' => 'leads.new', ...$this->body])->assertNotFound();
});

it('shows and tests what is on the screen, before it is saved', function (): void {
    Mail::fake();
    config(['mail.server_mailer' => 'array']);
    $this->actingAs($this->admin)->postJson('/admin/emails/preview', ['key' => 'access.code', ...$this->body])->assertOk()->assertJson(fn ($json) => $json->where('subject', 'Sam, 482913 is your sign-in code')->where('html', fn (string $html): bool => str_contains($html, '482913') && str_contains($html, 'Be quick')));
    $this->post('/admin/emails/test', ['key' => 'access.code', ...$this->body])->assertSessionHasNoErrors();
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($this->admin->email) && $mail->envelope()->subject === 'Sam, 482913 is your sign-in code');
    $this->get('/admin/emails/leads.new/edit')->assertInertia(fn ($page) => $page->component('messages/letter')->where('letter.isOwn', false)->has('letter.blocks', 3));
});

it('keeps a picture as a JPG that every mail program shows', function (): void {
    Storage::fake('media');
    $src = $this->actingAs($this->admin)->post('/admin/emails/picture', ['picture' => UploadedFile::fake()->image('home.png', 1600, 900)], ['Accept' => 'application/json'])->assertOk()->json('src');
    expect($src)->toMatch('#^/media/s/letters/[a-z0-9]{20}\.jpg$#');
    $this->get($src)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(Blocks::check(['subject' => 'x', 'blocks' => [['type' => 'picture', 'src' => $src]]], false)->passes())->toBeTrue();
    $this->post('/admin/emails/picture', ['picture' => UploadedFile::fake()->create('x.svg', 4, 'image/svg+xml')], ['Accept' => 'application/json'])->assertUnprocessable();
});

it('sends its own email by the bell to a role, and by email only to who said yes', function (): void {
    Mail::fake();
    config(['mail.server_mailer' => 'array']);
    [$yes, $no, $buyer] = User::factory()->count(3)->create();
    app(Memberships::class)->join($yes, Role::Socialiser);
    app(Memberships::class)->join($no, Role::Socialiser);
    app(Memberships::class)->join($buyer, Role::Buyer);
    $this->actingAs($yes)->put('/alerts/choices', ['email' => ['news' => true], 'text' => ['lead' => true], 'quiet_from' => '21:00', 'quiet_to' => '07:00', 'quiet_emails' => false, 'zone' => 'Australia/Melbourne'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post('/admin/emails', ['name' => 'Spring', 'start' => 'news'])->assertRedirect();
    $one = Edition::query()->sole();
    $this->get("/admin/emails/{$one->name()}")->assertOk()->assertSee('Something new for you');
    $send = fn (array $more = []) => $this->post("/admin/emails/{$one->name()}/send", ['role' => 'socialiser', 'sure' => true, ...$more]);
    $send()->assertNotFound();
    app(Features::class)->change('messages.news', Audience::Everyone, 'test');
    $this->getJson('/admin/emails/people?role=socialiser')->assertExactJson(['bell' => 2, 'email' => 1]);
    $send(['sure' => false])->assertSessionHasErrors('sure');
    $send(['role' => 'admin'])->assertSessionHasErrors('role');
    $send(['role' => 'advertiser'])->assertSessionHasErrors('role');
    $send()->assertSessionHasNoErrors();
    expect(DB::table('alerts')->where('kind', 'news')->pluck('user_id')->sort()->values()->all())->toBe([$yes->id, $no->id]);
    Mail::assertQueued(LetterMail::class, 1);
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($yes->email) && str_contains($mail->render(), 'Stop these emails') && str_contains($mail->render(), 'Something new for you'));
    // The same people never get it twice on one day, and an email on its way stays.
    $send()->assertSessionHasErrors('role');
    $this->delete("/admin/emails/{$one->name()}")->assertSessionHasErrors('key');

    auth()->logout();
    $this->get("/news/{$yes->id}/stop")->assertForbidden();
    $this->get(URL::signedRoute('news.stop', ['id' => $yes->id]))->assertOk();
    expect(DB::table('alert_choices')->where('user_id', $yes->id)->where('email->news', true)->exists())->toBeFalse();
});

it('starts from emails that are right, and reads what AI wrote', function (): void {
    foreach (Starts::ALL as $start) {
        expect(Blocks::check(['subject' => $start['subject'], 'blocks' => $start['blocks']], false)->passes())->toBeTrue();
    }

    $read = Drafts::read("SUBJECT: See your week\n\n# Your week\nHi {first},\n- one\n- two\n> A tip\n[button] Open | /dashboard\n[button] Bad | https://bad.test");
    expect($read)->toBe(['subject' => 'See your week', 'blocks' => [['type' => 'heading', 'text' => 'Your week'], ['type' => 'text', 'text' => 'Hi {first},'], ['type' => 'list', 'text' => "one\ntwo"], ['type' => 'box', 'text' => 'A tip'], ['type' => 'button', 'label' => 'Open', 'link' => '/dashboard'], ['type' => 'text', 'text' => '[button] Bad | https://bad.test']]])
        ->and(Drafts::read('Sorry, I cannot do that.'))->toBeNull();
});
