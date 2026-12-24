<?php

declare(strict_types=1);

use App\Modules\Integrations\Contracts\Credentials;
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
