<?php

declare(strict_types=1);

use App\Modules\Integrations\Integration;
use App\Modules\Measure\Counting;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;

beforeEach(function (): void {
    foreach (['module.measure', 'site.public'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }

    app(Settings::class)->set('measure.advice', 'Our lawyer, 1 June 2027', 'test');
    Integration::query()->create(['service' => 'google-analytics', 'credentials' => ['measurement_id' => 'G-ABC1234567'], 'is_on' => true]);
    Integration::query()->create(['service' => 'meta-pixel', 'credentials' => ['pixel_id' => '123456789012345'], 'is_on' => true]);
    $this->rules = fn ($answer): string => (string) $answer->headers->get('Content-Security-Policy');
});

it('asks first, and lets nothing in before a yes', function (): void {
    $answer = $this->get('/about')->assertInertia(fn ($page) => $page->where('measure.said', null)->where('measure.google', null)->where('measure.meta', null));
    expect(($this->rules)($answer))->not->toContain('google')->not->toContain('facebook');
});

it('opens the page for Google and Meta after a yes, on public pages only', function (): void {
    $this->postJson('/choice', ['yes' => true])->assertOk()->assertCookie(Counting::COOKIE, 'yes');
    $answer = $this->withCookie(Counting::COOKIE, 'yes')->get('/about')->assertInertia(fn ($page) => $page->where('measure.google', 'G-ABC1234567')->where('measure.meta', '123456789012345'));
    expect(($this->rules)($answer))->toContain("script-src 'self' 'nonce-", 'https://www.googletagmanager.com', 'https://connect.facebook.net');

    foreach (['/login', '/join', '/help'] as $private) {
        expect(($this->rules)($this->withCookie(Counting::COOKIE, 'yes')->get($private)))->not->toContain('google')->not->toContain('facebook');
    }
});

it('takes a no, and a browser that says no by itself', function (): void {
    $this->withCookie(Counting::COOKIE, 'no')->get('/about')->assertInertia(fn ($page) => $page->where('measure.said', 'no')->where('measure.google', null));
    $answer = $this->withCookie(Counting::COOKIE, 'yes')->withHeader('Sec-GPC', '1')->get('/about')->assertInertia(fn ($page) => $page->where('measure.said', 'no')->where('measure.google', null));
    expect(($this->rules)($answer))->not->toContain('google');
});

it('asks nothing without the lawyer or without a service', function (): void {
    app(Settings::class)->set('measure.advice', '', 'test');
    $this->get('/about')->assertInertia(fn ($page) => $page->where('measure', null));
    app(Settings::class)->set('measure.advice', 'Yes', 'test');
    Integration::query()->update(['is_on' => false]);
    $this->get('/about')->assertInertia(fn ($page) => $page->where('measure', null));
});

it('never counts where the address is a key', function (string $path, bool $isPublic): void {
    expect(preg_match('#'.Counting::PAGES.'#', $path) === 1)->toBe($isPublic);
})->with([['/', true], ['/search', true], ['/property/1-bay-road-9', true], ['/suburb/lara', true], ['/groups/surf-club-1', true], ['/campaigns/stop/abc', false], ['/talk/1/abc', false], ['/review/abc', false], ['/dashboard', false], ['/rooms/1', false], ['/login', false], ['/propertyx', false], ['/admin/people', false], ['/meet/abc', false], ['/early/abc', false]]);
