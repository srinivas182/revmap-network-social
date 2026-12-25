<?php

declare(strict_types=1);

use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\Cache;

it('switches a module off at once and records why', function (): void {
    $this->actingAs(staff());
    $this->get('/admin/design-guide')->assertOk();

    $this->put('/admin/switches/module.design-guide', ['audience' => 'off', 'reason' => 'Testing the switch'])->assertRedirect();

    $this->get('/admin/design-guide')->assertNotFound();
    $this->get('/admin/health')->assertOk();
    $this->assertDatabaseHas('audit_log', ['action' => 'switch.changed', 'reason' => 'Testing the switch']);
});

it('asks for a reason', function (): void {
    $this->actingAs(staff())->put('/admin/switches/module.design-guide', ['audience' => 'off'])->assertSessionHasErrors('reason');
});

it('checks and saves a setting', function (): void {
    $this->actingAs(staff());
    $this->put('/admin/settings/backups.keep-days', ['value' => 2, 'reason' => 'Too short'])->assertSessionHasErrors('value');
    $this->put('/admin/settings/backups.keep-days', ['value' => 60, 'reason' => 'Keep longer'])->assertSessionHasNoErrors();

    expect(app(Settings::class)->get('backups.keep-days'))->toBe(60);
});

it('refuses a switch or setting that does not exist', function (): void {
    $this->actingAs(staff());
    $this->put('/admin/switches/nothing', ['audience' => 'off', 'reason' => 'Test'])->assertNotFound();
    $this->put('/admin/settings/nothing', ['value' => 1, 'reason' => 'Test'])->assertNotFound();
});

it('shows how busy the days were and how many changes have a reason', function (): void {
    $this->actingAs(staff());
    $this->put('/admin/settings/backups.keep-days', ['value' => 60, 'reason' => 'Keep longer']);
    $this->put('/admin/switches/module.design-guide', ['audience' => 'off', 'reason' => 'Not now']);
    Cache::flush();

    $this->get('/admin/activity')->assertInertia(fn ($page) => $page->has('days', 28)->where('days.27.total', fn (int $total): bool => $total >= 2)->where('people', 1)->where('reasons', 100)->has('parts.0.key'));
});
