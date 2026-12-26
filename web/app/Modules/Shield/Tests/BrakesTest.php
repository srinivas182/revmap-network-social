<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Shield\Alarm;
use App\Modules\Shield\Brakes;
use App\Modules\Shield\MailNames;
use App\Modules\Shield\Protections;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Settings\Settings;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->withExceptionHandling();
    foreach (app(ModuleRegistry::class)->all() as $module) {
        $module->isCore() || app(Features::class)->change($module->switchKey(), Audience::Everyone, 'test');
    }

    $this->stop = fn (string $key, bool $on = true) => app(Settings::class)->set("shield.stop-{$key}", $on, 'test');
});

it('stops one part for everyone, and only that part', function (string $key, string $path, string $other): void {
    ($this->stop)($key);
    $this->actingAs(User::factory()->create());
    $key === 'join' && auth()->logout();
    $answer = $this->postJson($path, []);
    expect($answer->status())->toBe($key === 'machines' ? 503 : 422)->and((string) $answer->json('message'))->toBe(Brakes::ALL[$key][2]);
    expect((string) $this->postJson($other, [])->json('message'))->not->toBe(Brakes::ALL[$key][2]);
    ($this->stop)($key, false);
    expect((string) $this->postJson($path, [])->json('message'))->not->toBe(Brakes::ALL[$key][2]);
})->with([['join', '/join', '/login'], ['write', '/messages/1', '/tasks'], ['money', '/payout', '/tasks'], ['machines', '/feeds/'.str_repeat('a', 48), '/tasks']]);

it('still lets people report, refuse and cancel', function (): void {
    ($this->stop)('write');
    ($this->stop)('money');
    $this->actingAs(User::factory()->create());
    expect((string) $this->postJson('/messages/1/report', [])->json('message'))->not->toBe(Brakes::ALL['write'][2])
        ->and((string) $this->postJson('/payout/1/cancel', [])->json('message'))->not->toBe(Brakes::ALL['money'][2]);
});

it('lets people look while a part is stopped', function (): void {
    ($this->stop)('join');
    $this->get('/join')->assertOk();
});

it('is pressed by the security team, with a reason, after they prove who they are', function (): void {
    $hq = staff();
    $this->actingAs($hq)->withSession(['confirmed_at' => 0])->get('/admin/security')->assertInertia(fn ($page) => $page->has('brakes', 5)->where('brakes.0.on', false));
    $this->withoutMiddleware(EnsureRecentSignIn::class);
    $this->post('/admin/security/stop', ['key' => 'join', 'on' => true])->assertSessionHasErrors('reason');
    $this->post('/admin/security/stop', ['key' => 'join', 'on' => true, 'reason' => 'False accounts'])->assertSessionHas('message', 'Nobody new can join: stopped now.');
    expect(app(Settings::class)->get('shield.stop-join'))->toBeTrue()->and(DB::table('audit_log')->where('action', 'security.stopped')->value('reason'))->toBe('False accounts');
    $this->post('/admin/security/stop', ['key' => 'join', 'on' => false])->assertSessionHas('message', 'Nobody new can join: goes on again.');
});

it('sees if a stranger can send emails in our name', function (array $lines, bool $ok): void {
    app(Settings::class)->set('messages.sender-email', 'hello@sre.test', 'test');
    app()->instance(MailNames::class, new MailNames(app(Settings::class), fn (string $name): array => $lines[$name] ?? []));
    $found = collect(app(Protections::class)->all())->firstWhere('label', 'Nobody can send emails in our name');
    expect($found['ok'])->toBe($ok);
})->with([
    'nothing' => [[], false], 'only looks' => [['sre.test' => ['v=spf1 include:spf.brevo.com -all'], 'brevo1._domainkey.sre.test' => ['k=rsa; p=x'], '_dmarc.sre.test' => ['v=DMARC1; p=none']], false],
    'refuses' => [['sre.test' => ['v=spf1 include:spf.brevo.com -all'], 'brevo1._domainkey.sre.test' => ['k=rsa; p=x'], '_dmarc.sre.test' => ['v=DMARC1; p=quarantine']], true],
]);

it('raises an alarm when a fault becomes known in a part that we use', function (): void {
    $version = InstalledVersions::getPrettyVersion('laravel/framework');
    Http::fake(['packagist.org/*' => Http::response(['advisories' => ['laravel/framework' => [['advisoryId' => 'A1', 'title' => 'A bad fault', 'affectedVersions' => '>=1.0,<999', 'severity' => 'high', 'cve' => 'CVE-2027-1'], ['advisoryId' => 'A2', 'title' => 'An old one', 'affectedVersions' => '<5.0|>=6.0,<6.1', 'severity' => 'high', 'cve' => null]]]])]);
    $this->artisan('shield:parts')->assertSuccessful();
    $this->artisan('shield:parts');
    expect(Alarm::query()->sole()->only(['level', 'title']))->toBe(['level' => 'high', 'title' => 'A fault is known in laravel/framework'])->and($version)->not->toBeNull();
});

it('tells someone who finds a hole where to go', function (): void {
    $this->get('/.well-known/security.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8')->assertSee('Contact: mailto:')->assertSee('Expires: ');
});

it('sends the lines that keep other websites out', function (): void {
    $this->get('/login')->assertHeader('Cross-Origin-Resource-Policy', 'same-origin')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
});
