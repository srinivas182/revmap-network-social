<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\Mailbox\Mail;
use App\Modules\Mailbox\MailFile;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail as Post;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Post::fake();
    Storage::fake('local');

    foreach (['module.mailbox', 'inbox.on'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    $this->agency = Agency::query()->create(['name' => 'Coast Realty', 'owner_id' => User::factory()->create()->id]);
    $this->person = function (string $name, Role $role, ?Agency $agency = null): User {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, 'active')->id])->save();

        return $user;
    };
    $this->mia = ($this->person)('Mia Chen', Role::Buyer);
    $this->noah = ($this->person)('Noah Reid', Role::Agent, $this->agency);
    $this->zoe = ($this->person)('Zoe Park', Role::Agent, $this->agency);
    $this->tom = ($this->person)('Tom Hale', Role::Socialiser);
    $this->send = fn (User $from, array $with = []) => $this->actingAs($from)->post('/mail', ['send' => true, 'to' => [$this->noah->id], 'subject' => 'The garden', 'body' => 'How large is it?', ...$with]);
    $this->box = fn (User $user, string $box = 'inbox'): array => array_column($this->actingAs($user)->get("/mail?box={$box}")->assertOk()->inertiaProps('mails'), 'subject');
});

it('sends to people, with copies that keep their secret', function (): void {
    ($this->send)($this->mia, ['cc' => [$this->zoe->id], 'bcc' => [$this->tom->id, $this->zoe->id], 'files' => [UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\n%%EOF")]])->assertSessionHasNoErrors();
    $mail = Mail::query()->sole();
    expect(($this->box)($this->noah))->toBe(['The garden'])->and(($this->box)($this->mia, 'sent'))->toBe(['The garden'])->and(($this->box)($this->mia))->toBe([])
        ->and(DB::table('mail_boxes')->where('user_id', $this->zoe->id)->pluck('part')->all())->toBe(['cc'])
        ->and(DB::table('alerts')->where('user_id', $this->noah->id)->value('title'))->toBe('Mia sent you an SRE Mail');

    $seen = $this->actingAs($this->noah)->get("/mail/{$mail->id}")->assertOk()->inertiaProps('mail.letters.0');
    expect($seen['bcc'])->toBe([])->and(array_column($seen['cc'], 'name'))->toBe(['Zoe Park'])->and(json_encode($seen))->not->toContain($this->mia->email, 'Tom');
    expect(array_column($this->actingAs($this->tom)->get("/mail/{$mail->id}")->inertiaProps('mail.letters.0.bcc'), 'name'))->toBe(['Me']);
    expect($this->actingAs($this->mia)->get("/mail/{$mail->id}")->inertiaProps('mail.letters.0.bcc'))->toHaveCount(1);

    $file = MailFile::query()->sole();
    expect(Storage::disk('local')->get($file->path))->not->toContain('PDF');
    $this->actingAs($this->noah)->get("/mail/files/{$file->id}")->assertOk();
    $other = ($this->person)('Ann Other', Role::Buyer);
    $this->actingAs($other)->get("/mail/{$mail->id}")->assertNotFound();
    $this->get("/mail/files/{$file->id}")->assertNotFound();
});

it('keeps drafts, and answers in the same conversation', function (): void {
    $this->actingAs($this->mia)->post('/mail', ['send' => false, 'to' => [$this->noah->id], 'body' => 'Not ready'])->assertSessionHasNoErrors();
    $draft = Mail::query()->sole();
    expect(($this->box)($this->mia, 'drafts'))->toBe(['No subject'])->and(($this->box)($this->noah))->toBe([]);
    $this->actingAs($this->noah)->get("/mail/{$draft->id}")->assertNotFound();
    $this->post('/mail', ['id' => $draft->id, 'send' => true, 'to' => [$this->mia->id], 'subject' => 'Mine', 'body' => 'Mine'])->assertNotFound();
    expect(array_column($this->actingAs($this->mia)->get("/mail/{$draft->id}")->inertiaProps('draft.to'), 'name'))->toBe(['Noah Reid']);
    ($this->send)($this->mia, ['id' => $draft->id, 'subject' => ''])->assertSessionHasErrors('subject');
    ($this->send)($this->mia, ['id' => $draft->id, 'to' => []])->assertSessionHasErrors('to');
    ($this->send)($this->mia, ['id' => $draft->id])->assertSessionHasNoErrors();
    ($this->send)($this->noah, ['answers' => $draft->id, 'to' => [$this->mia->id], 'subject' => 'Re: The garden', 'body' => '80 square metres.'])->assertSessionHasNoErrors();
    expect(Mail::query()->count())->toBe(2)->and($this->actingAs($this->mia)->get("/mail/{$draft->id}")->inertiaProps('mail.letters'))->toHaveCount(2);
});

it('moves mail to spam and trash and back, for one person only', function (): void {
    ($this->send)($this->mia, ['cc' => [$this->zoe->id]]);
    $id = Mail::query()->sole()->id;
    $do = fn (string $what) => $this->actingAs($this->noah)->put('/mail', ['ids' => [$id], 'do' => $what])->assertRedirect();
    $do('star');
    $do('spam');
    $do('trash');
    expect(($this->box)($this->noah))->toBe([])->and(($this->box)($this->noah, 'trash'))->toBe(['The garden'])->and(($this->box)($this->zoe))->toBe(['The garden']);
    $do('back');
    expect(($this->box)($this->noah))->toBe(['The garden'])->and(($this->box)($this->noah, 'star'))->toBe(['The garden']);
    $do('trash');
    $this->travel(31)->days();
    $this->artisan('mailbox:clean');
    expect(($this->box)($this->noah, 'trash'))->toBe([])->and(($this->box)($this->zoe))->toBe(['The garden']);
    $this->actingAs($this->zoe)->put('/mail', ['ids' => [$id], 'do' => 'trash']);
    $this->put('/mail', ['ids' => [$id], 'do' => 'gone']);
    $this->actingAs($this->mia)->put('/mail', ['ids' => [$id], 'do' => 'trash']);
    $this->put('/mail', ['ids' => [$id], 'do' => 'gone']);
    $this->artisan('mailbox:clean');
    expect(Mail::query()->count())->toBe(0);
});

it('uses the rules of chat, and SRE reads only what is reported', function (): void {
    DB::table('chat_closed')->insert(['user_id' => $this->tom->id, 'created_at' => now()]);
    ($this->send)($this->mia, ['to' => [$this->tom->id]])->assertSessionHasErrors(['to' => 'Tom: This person does not take new messages.']);
    expect(Mail::query()->count())->toBe(0);
    ($this->send)($this->tom)->assertSessionHasNoErrors();
    // Whoever wrote first gets an answer.
    ($this->send)($this->noah, ['to' => [$this->tom->id]])->assertSessionHasNoErrors();

    $id = Mail::query()->where('from_id', $this->tom->id)->sole()->id;
    $staff = User::factory()->create(['is_staff' => true, 'staff_areas' => null]);
    expect($this->actingAs($staff)->get('/admin/mail-reports')->assertOk()->inertiaProps('reports'))->toBe([]);
    $this->actingAs($this->tom)->post("/mail/{$id}/report", ['why' => 'spam'])->assertNotFound();
    $this->actingAs($this->noah)->post("/mail/{$id}/report", ['why' => 'spam'])->assertRedirect('/mail');
    $report = $this->actingAs($staff)->get('/admin/mail-reports')->inertiaProps('reports.0');
    expect($report['writer'])->toBe('Tom Hale');
    $this->put("/admin/mail-reports/{$report['id']}", ['decision' => 'stopped'])->assertRedirect();
    expect(app(Conversations::class)->mayWrite($this->tom->id))->toBeFalse()->and(($this->box)($this->noah, 'spam'))->toBe([]);
    ($this->send)($this->tom)->assertSessionHasErrors('to');
});

it('can be for a few only', function (): void {
    $staff = User::factory()->create(['is_staff' => true, 'staff_areas' => null]);
    $put = fn (array $with) => $this->actingAs($staff)->put('/admin/switches/module.mailbox', ['audience' => 'chosen', 'reason' => 'A few first', ...$with]);
    $put([])->assertSessionHasErrors('audience');
    $put(['people' => [$this->tom->id]])->assertSessionHasNoErrors();
    $this->actingAs($this->tom)->get('/mail')->assertOk();
    $this->actingAs($this->mia)->get('/mail')->assertNotFound();
    $put(['agencies' => [$this->agency->id]])->assertSessionHasNoErrors();
    $this->actingAs($this->noah)->get('/mail')->assertOk();
    $this->actingAs($this->tom)->get('/mail')->assertNotFound();
    $put(['roles' => ['buyer']])->assertSessionHasNoErrors();
    $this->actingAs($this->mia)->get('/mail')->assertOk();
    expect($this->actingAs($staff)->getJson('/admin/switch-people?q=noah')->json('*.name'))->toContain('Noah Reid');
    app(Features::class)->change('module.mailbox', Audience::Everyone, 'test');
    $this->actingAs($this->tom)->get('/mail')->assertOk();
});

it('puts the next mails of an unwanted sender in Spam too, until one is taken out', function (): void {
    ($this->send)($this->mia);
    $id = Mail::query()->sole()->id;
    $this->actingAs($this->noah)->put('/mail', ['ids' => [$id], 'do' => 'spam']);
    ($this->send)($this->mia, ['subject' => 'Again', 'cc' => [$this->zoe->id]])->assertSessionHasNoErrors();
    ($this->send)($this->tom, ['subject' => 'From Tom']);
    expect(($this->box)($this->noah))->toBe(['From Tom'])->and(($this->box)($this->noah, 'spam'))->toBe(['Again', 'The garden'])->and(($this->box)($this->zoe))->toBe(['Again'])
        ->and(DB::table('alerts')->where('user_id', $this->noah->id)->where('title', 'like', 'Mia%')->count())->toBe(1);
    $this->actingAs($this->noah)->put('/mail', ['ids' => [$id], 'do' => 'inbox']);
    ($this->send)($this->mia, ['subject' => 'Third']);
    expect(($this->box)($this->noah))->toContain('Third');
});

it('tells two people with one name apart', function (): void {
    $other = ($this->person)('Zoe Park', Role::Agent, Agency::query()->create(['name' => 'Hill Homes', 'owner_id' => User::factory()->create()->id]));
    $found = collect($this->actingAs($this->mia)->getJson('/mail/people?q=Zoe')->json())->keyBy('id');
    expect($found[$this->zoe->id]['more'])->toContain('Coast Realty')->not->toContain('No. ')->and($found[$other->id]['more'])->toContain('Hill Homes');
});
