<?php

declare(strict_types=1);

use App\Modules\Integrations\Catalogue;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Integrations\Guides;
use App\Modules\Integrations\Integrations;
use App\Modules\Integrations\Service;
use App\Modules\Integrations\TestResult;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->actingAs(staff());
    $this->secret = 'xkeysib-'.str_repeat('a', 20).'9876';
});

it('saves, tests and switches on a service without a developer', function (): void {
    Http::fake(['api.brevo.com/*' => Http::response(['email' => 'x'])]);

    $this->put('/admin/integrations/brevo', ['api_key' => $this->secret])->assertSessionHasNoErrors();
    expect(app(Credentials::class)->for('brevo'))->toBeNull();

    $this->put('/admin/integrations/brevo/switch', ['on' => true])->assertSessionHasErrors('on');
    $this->post('/admin/integrations/brevo/test');
    $this->put('/admin/integrations/brevo/switch', ['on' => true])->assertSessionHasNoErrors();

    expect(app(Credentials::class)->for('brevo'))->toBe(['api_key' => $this->secret]);
    Http::assertSent(fn ($request): bool => $request->hasHeader('api-key', $this->secret));
});

it('never shows, stores or logs a key in plain text', function (): void {
    $this->put('/admin/integrations/brevo', ['api_key' => $this->secret]);

    expect(DB::table('integrations')->value('credentials'))->not->toContain($this->secret)
        ->and($this->get('/admin/integrations/brevo')->getContent())->not->toContain($this->secret)->toContain('ends in 9876')
        ->and(json_encode(DB::table('audit_log')->get()))->not->toContain($this->secret);
});

it('keeps the saved key when the box is left empty, and switches off when it changes', function (): void {
    Http::fake(['api.brevo.com/*' => Http::response()]);
    $this->put('/admin/integrations/brevo', ['api_key' => $this->secret]);
    $this->post('/admin/integrations/brevo/test');
    $this->put('/admin/integrations/brevo/switch', ['on' => true]);

    $this->put('/admin/integrations/brevo', ['api_key' => ''])->assertSessionHasNoErrors();
    expect(app(Credentials::class)->for('brevo'))->toBe(['api_key' => $this->secret]);

    $this->put('/admin/integrations/brevo', ['api_key' => 'xkeysib-new']);
    expect(app(Credentials::class)->for('brevo'))->toBeNull();
});

it('explains a refused key', function (): void {
    Http::fake(['api.brevo.com/*' => Http::response(status: 401)]);
    $this->put('/admin/integrations/brevo', ['api_key' => $this->secret]);
    $this->post('/admin/integrations/brevo/test');

    $this->assertDatabaseHas('integrations', ['service' => 'brevo', 'test_ok' => false, 'is_on' => false]);
});

it('refuses a key of the wrong kind and a service that comes later', function (): void {
    $this->put('/admin/integrations/brevo', ['api_key' => 'sk_live_wrong'])->assertSessionHasErrors('api_key');
    $this->get('/admin/integrations/whatsapp')->assertNotFound();
});

it('guides someone through every service, with links that open and pages that exist', function (): void {
    foreach (['module.payouts', 'site.public', 'search.site'] as $switch) {
        app(Features::class)->change((string) $switch, Audience::Everyone, 'test');
    }

    foreach (array_filter(app(Integrations::class)->services(), fn (Service $one): bool => $one->planned === null) as $key => $service) {
        $guide = Guides::for((string) $key);
        expect($guide)->not->toBeNull("{$key} has no guide");

        $this->get("/admin/integrations/{$key}")->assertOk()->assertInertia(fn ($page) => $page->has('service.guide.steps.0.words')->where('service.guide.cost', $guide->cost));

        foreach ($guide->steps as $step) {
            expect($step->open[1] ?? 'https://')->toStartWith('https://');
        }

        foreach (array_filter(array_column($guide->after, 'href')) as $page) {
            expect($this->get($page)->status())->toBeLessThan(400, "{$key} leads to {$page}");
        }
    }
});

it('gives Stripe our address and exactly the news that we read', function (): void {
    $code = (string) file_get_contents(app_path('Modules/Billing/NewsController.php'));
    preg_match_all("/'((?:checkout|payment_intent|refund|charge|mandate)\.[a-z_.]+)'/", $code, $read);

    expect(collect($read[1])->unique()->sort()->values()->all())->toBe(collect(Guides::STRIPE_NEWS)->sort()->values()->all())
        ->and(json_encode(Guides::for('stripe'), JSON_UNESCAPED_SLASHES))->toContain(url('/stripe/news'));
});

it('keeps the sender beside the key, and checks that Brevo knows it', function (): void {
    $this->get('/admin/integrations/brevo')->assertInertia(fn ($page) => $page->where('service.settings.1.key', 'messages.sender-email'));
    $this->put('/admin/integrations/brevo/settings', ['messages_sender-email' => 'not an address'])->assertSessionHasErrors('messages_sender-email');
    $this->put('/admin/integrations/brevo/settings', ['messages_company' => 'SRE', 'messages_sender-email' => 'team@sre.test', 'messages_address' => 'SRE Pty Ltd'])->assertSessionHasNoErrors();
    expect(app(Settings::class)->get('messages.sender-email'))->toBe('team@sre.test')->and(app(Settings::class)->get('messages.company'))->toBe('SRE');

    Http::fake(['*/v3/account' => Http::response(['email' => 'x']), '*/v3/senders' => Http::response(['senders' => [['email' => 'other@sre.test', 'active' => true]]]), '*/v3/senders/domains' => Http::response(['domains' => []])]);
    $this->put('/admin/integrations/brevo', ['api_key' => $this->secret]);
    $this->post('/admin/integrations/brevo/test')->assertSessionHas('message', fn (string $said): bool => str_contains($said, 'team@sre.test is not a confirmed sender'));
});

it('says when the AI account has no credits', function (): void {
    Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'Your credit balance is too low']], 400)]);
    $this->put('/admin/integrations/anthropic', ['api_key' => 'sk-ant-api-x'])->assertSessionHasNoErrors();
    $this->post('/admin/integrations/anthropic/test')->assertSessionHas('message', fn (string $said): bool => str_contains($said, 'no credits'));
});

it('tests every Stripe key that Stripe can answer for, and says when no webhook comes to us', function (): void {
    $known = 'pk_test_right';
    Http::fake(fn ($request) => match (true) {
        str_ends_with($request->url(), '/v1/tokens') => Http::response(['error' => ['message' => 'x']], $request->hasHeader('Authorization', "Bearer {$known}") ? 400 : 401),
        str_contains($request->url(), '/webhook_endpoints') => Http::response(['data' => [['url' => 'https://other.test', 'status' => 'enabled']]]),
        default => Http::response(['id' => 'cs_1', 'status' => 'open']),
    });
    $test = fn (string $publishable): TestResult => (collect(app(Catalogue::class)->all())->firstWhere('key', 'stripe')->test)(['publishable_key' => $publishable, 'secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_1']);

    expect($test('pk_test_wrongwords'))->ok->toBeFalse()->message->toContain('publishable key')
        ->and($test('pk_live_right'))->ok->toBeFalse()->message->toContain('live mode')
        ->and($test($known))->ok->toBeTrue()->message->toContain('no webhook in Stripe has the address');
});
