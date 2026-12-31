<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Integrations\Integration;
use App\Modules\Shield\Alarm;
use App\Modules\Shield\BreachCase;
use App\Modules\Shield\Contracts\Sign;
use App\Modules\Shield\Contracts\Watch;
use App\Modules\Shield\Log;
use App\Modules\Shield\NoAnswer;
use App\Modules\Shield\Scanner;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;

/** Speaks as ClamAV does: finds the harmless sample, refuses what is too big, and answers PING. */
function virusCheck(): string
{
    // Without this, PHP forgets the process, and stops it in the middle of a test.
    static $kept = [];

    // Tests run side by side, and another one can take the free port first. Then we ask for a new one.
    foreach (range(1, 5) as $try) {
        $free = stream_socket_server('tcp://127.0.0.1:0') ?: throw new RuntimeException('No free port.');
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($free, false), ':'), 1);
        fclose($free);
        $line = "tcp://127.0.0.1:{$port}";
        $kept[] = $scanner = Process::path(__DIR__)->start(['php', 'fake-clamd.php', $line]);

        foreach (range(1, 200) as $ignored) {
            if (! $scanner->running()) {
                break;
            }

            if (is_resource($open = @stream_socket_client($line, timeout: 1))) {
                fwrite($open, "zPING\0");
                $answer = (string) fread($open, 16);
                fclose($open);

                if (str_contains($answer, 'PONG')) {
                    break 2;
                }
            }

            usleep(50_000);
        }
    }

    config(['shield.scanner' => "127.0.0.1:{$port}"]);

    return $line;
}

beforeEach(function (): void {
    Mail::fake();
    app(Features::class)->change('module.shield', Audience::Everyone, 'test');
    $this->boss = staff();
});

it('raises an alert about a made-up attack within five minutes, once, and tells the team', function (): void {
    $this->actingAs($this->boss)->post('/admin/security/practice')->assertSessionHasNoErrors();
    expect(Alarm::query()->count())->toBe(0);

    // The clock finds it, as it would find a real one.
    $this->travel(1)->minutes();
    $this->artisan('shield:look')->assertSuccessful();
    $this->travel(3)->minutes();
    $this->artisan('shield:look');

    expect(Alarm::query()->pluck('key')->sort()->values()->all())->toBe(['account.'.sha1('practice@example.invalid').'.practice', 'address.192.0.2.10.practice']);
    expect(Alarm::query()->get()->every(fn (Alarm $one): bool => $one->is_drill && $one->created_at->diffInMinutes($one->first_at) < 5))->toBeTrue();
    expect(DB::table('alerts')->where('user_id', $this->boss->id)->where('key', 'like', 'security.%')->count())->toBe(2);

    // Nothing real was touched: no address closed, and the numbers stay at nothing.
    expect(DB::table('closed_addresses')->count())->toBe(0);
    $page = $this->get('/admin/security')->assertOk();
    expect($page->inertiaProps('sums.wrong'))->toBe(0)->and($page->inertiaProps('alerts'))->toHaveCount(2);
});

it('stays quiet when a few people forget their password', function (): void {
    foreach (range(1, 6) as $one) {
        app(Log::class)->keep(Sign::Wrong, '203.0.113.5', "person{$one}@example.test", null);
    }

    $this->artisan('shield:look');
    expect(Alarm::query()->count())->toBe(0);
});

it('closes sign-in for an address that tries a stolen list, and opens it again', function (): void {
    foreach (range(1, 10) as $one) {
        app(Log::class)->keep(Sign::Wrong, '127.0.0.1', "person{$one}@example.test", null);
    }

    $this->artisan('shield:look');
    expect(app(Watch::class)->isClosed('127.0.0.1'))->toBeTrue()->and(Alarm::query()->sole()->title)->toBe('One address tries many accounts');

    $user = User::factory()->create();
    $this->post('/login', ['email' => $user->email]);
    $this->post('/login/answer', ['answer' => lastCode($user->email)])->assertSessionHasErrors('answer');
    $this->assertGuest();

    $this->actingAs($this->boss)->withSession(['auth.password_confirmed_at' => time()])->delete('/admin/security/addresses', ['address' => '127.0.0.1'])->assertSessionHasNoErrors();
    expect(app(Watch::class)->isClosed('127.0.0.1'))->toBeFalse();
});

it('keeps one row for the same thing in one minute, and no email in it', function (): void {
    foreach (range(1, 50) as $ignored) {
        app(Log::class)->keep(Sign::Wrong, '203.0.113.5', 'Mia@example.test', null);
    }

    $row = DB::table('security_signs')->sole();
    expect($row->times)->toBe(50)->and(json_encode($row))->not->toContain('example.test');
});

it('gives an alert an owner and an end', function (): void {
    app(Log::class)->keep(Sign::NotMe, '203.0.113.5', 'mia@example.test', null, ['device' => 'Chrome on Windows']);
    $this->artisan('shield:look');
    $id = Alarm::query()->sole()->id;

    $this->actingAs($this->boss)->post("/admin/security/alerts/{$id}", ['state' => 'looking'])->assertSessionHasNoErrors();
    $this->post("/admin/security/alerts/{$id}", ['state' => 'closed'])->assertSessionHasErrors('reason');
    $this->post("/admin/security/alerts/{$id}", ['state' => 'closed', 'reason' => 'Called her. All is well.']);
    expect(Alarm::query()->sole())->state->toBe('closed')->owner_id->toBe($this->boss->id);

    // The same sign does not wake the team again.
    $this->artisan('shield:look');
    expect(Alarm::query()->count())->toBe(1);
});

it('lets only the people for security in', function (): void {
    $other = staff();
    $other->forceFill(['staff_areas' => ['support']])->save();
    $this->actingAs($other)->get('/admin/security')->assertForbidden();
    $this->actingAs($this->boss)->get('/admin/security/plan')->assertOk();
});

it('keeps the time and the notes of a data breach', function (): void {
    $this->actingAs($this->boss)->withSession(['auth.password_confirmed_at' => time()]);
    $this->post('/admin/security/plan', ['title' => 'A laptop was stolen', 'practice' => true])->assertSessionHasNoErrors();
    $this->post('/admin/security/plan', ['title' => 'Another one', 'practice' => true])->assertStatus(409);
    $case = BreachCase::query()->sole();
    $this->post("/admin/security/plan/{$case->id}/step", ['step' => 'call', 'note' => 'Called all three.']);
    $this->post("/admin/security/plan/{$case->id}/step", ['step' => 'call', 'note' => 'And the insurance.']);
    $this->post("/admin/security/plan/{$case->id}/step", ['step' => 'nothing', 'note' => 'Called.'])->assertSessionHasErrors('step');

    $page = $this->get('/admin/security/plan');
    expect($page->inertiaProps('case.daysLeft'))->toBe(30)->and($page->inertiaProps('steps.0.done.note'))->toBe("Called all three.\nAnd the insurance.");
    $this->post("/admin/security/plan/{$case->id}/close", ['reason' => 'The practice is over.']);
    expect($this->get('/admin/security/plan')->inertiaProps('case'))->toBeNull();
});

it('finds the harmless sample in a file, and lets a clean one through', function (): void {
    virusCheck();
    $this->artisan('shield:try-files')->assertSuccessful();
    expect(app(Scanner::class)->answers())->toBeTrue();

    $big = tmpfile();
    fwrite($big, str_repeat('a', 3_000_000));
    rewind($big);
    expect(fn () => app(Scanner::class)->check($big))->toThrow(NoAnswer::class);
});

it('checks every file that anyone sends before a page sees it', function (): void {
    app(Features::class)->change('shield.files', Audience::Everyone, 'test');
    $send = fn (string $words) => $this->actingAs($this->boss)->post('/profile', ['photo' => UploadedFile::fake()->createWithContent('me.jpg', $words)]);

    // No virus check, no file.
    config(['shield.scanner' => '127.0.0.1:1']);
    $send('hello')->assertSessionHasErrors(['photo' => 'We cannot check files for viruses right now. Please try again in a few minutes.']);

    virusCheck();
    $send(Scanner::sample())->assertSessionHasErrors(['photo' => 'This file holds a virus, so we did not save it. Please check your computer, and send another file.']);
    expect(DB::table('security_signs')->pluck('what')->sort()->values()->all())->toBe(['bad-file', 'no-check']);
    expect(session('errors')?->get('photo'))->not->toBeNull();

    $send('hello');
    expect(DB::table('security_signs')->count())->toBe(2);

    // Too big is no alarm. It is a file that is too big.
    $this->post('/profile', ['photo' => UploadedFile::fake()->create('big.jpg', 26_000)])->assertSessionHasErrors(['photo' => 'This file is too big. Please use one under 25 MB.']);
    expect(DB::table('security_signs')->count())->toBe(2);

    $this->artisan('shield:look');
    expect(Alarm::query()->pluck('title')->sort()->values()->all())->toBe(['A file with a virus was stopped', 'The virus check does not answer']);
});

it('believes the country only when Cloudflare stands in front', function (): void {
    $ask = fn (): ?string => app(Watch::class)->country(request()->duplicate(server: ['HTTP_CF_IPCOUNTRY' => 'RU']));
    expect($ask())->toBeNull();
    app(Settings::class)->set('shield.cloudflare', true, 'test');
    expect($ask())->toBe('RU');
});

it('forgets the log when its days are over', function (): void {
    DB::table('security_signs')->insert(['minute' => now()->subDays(91), 'what' => 'wrong', 'address' => '203.0.113.5']);
    app(Log::class)->keep(Sign::Wrong, '203.0.113.5', null, null);
    $this->artisan('shield:tidy');
    expect(DB::table('security_signs')->count())->toBe(1);
});

it('says when a key of an outside service is too old', function (): void {
    Integration::query()->create(['service' => 'brevo', 'credentials' => ['api_key' => 'x'], 'is_on' => true]);
    $said = fn (): array => collect($this->actingAs($this->boss)->get('/admin/security')->inertiaProps('protections'))->firstWhere('label', 'Keys are changed on time');
    expect($said()['ok'])->toBeTrue();
    $this->travel(181)->days();
    expect($said())->ok->toBeFalse()->words->toBe('Brevo is too old');
});
