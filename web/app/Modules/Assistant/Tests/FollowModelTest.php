<?php

declare(strict_types=1);

use App\Modules\Integrations\Contracts\Credentials;
use App\Platform\Settings\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->mock(Credentials::class)->shouldReceive('for')->andReturn(['api_key' => 'sk-ant-api-x']);
    $this->works = true;
    Http::preventStrayRequests();
    Http::fake(fn (Request $request) => str_contains($request->url(), '/v1/models')
        ? Http::response(['data' => [
            ['id' => 'claude-opus-9', 'created_at' => '2027-06-01T00:00:00Z'], ['id' => 'claude-sonnet-6', 'created_at' => '2027-05-01T00:00:00Z'], ['id' => 'claude-sonnet-5-6', 'created_at' => '2026-10-01T00:00:00Z'],
        ]])
        : ($this->works ? Http::response(['content' => [['type' => 'text', 'text' => 'A home that people may walk through.']], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 9, 'output_tokens' => 9]]) : Http::response(status: 400)));
});

it('moves to a newer model of the same family after a test question', function (): void {
    $this->artisan('assistant:model')->assertSuccessful();

    expect(app(Settings::class)->get('assistant.model'))->toBe('claude-sonnet-6');
    Http::assertSent(fn (Request $request): bool => ($request->data()['model'] ?? null) === 'claude-sonnet-6');
});

it('keeps the old one when the new one fails, or when HQ wants to choose', function (): void {
    $this->works = false;
    $this->artisan('assistant:model');
    expect(app(Settings::class)->get('assistant.model'))->toBe('claude-sonnet-5-6');

    $this->works = true;
    app(Settings::class)->set('assistant.follow-model', false, 'test');
    $this->artisan('assistant:model');
    expect(app(Settings::class)->get('assistant.model'))->toBe('claude-sonnet-5-6');
});
