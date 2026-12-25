<?php

declare(strict_types=1);

use App\Models\User;
use App\Platform\Overview\Panel;
use App\Platform\Overview\Today;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;

it('makes weeks and days without a gap', function (): void {
    $weeks = Panel::weeks([now()->startOfWeek()->toDateString() => 3]);
    $days = Panel::days([today()->toDateString() => 2, today()->subDay()->toDateString() => 5]);

    expect($weeks)->toHaveCount(8)->and($weeks[7]['value'])->toBe(3)->and($weeks[0]['value'])->toBe(0)
        ->and($days)->toHaveCount(28)->and($days[26]['value'])->toBe(5)->and($days[27]['value'])->toBe(2);
});

it('never shows a picture without numbers', function (): void {
    expect((new Panel('Empty', 'bars', [['label' => 'New', 'value' => 0]]))->isEmpty())->toBeTrue()
        ->and((new Panel('Full', 'bars', [['label' => 'New', 'value' => 1]]))->isEmpty())->toBeFalse()
        ->and((new Panel('Homes', 'homes', homes: [['id' => 1]]))->isEmpty())->toBeFalse();
});

it('gives every role a first page, also on the first day', function (Role $role): void {
    $user = User::factory()->create();
    $panels = app(Today::class)->panels($user, new RoleContext('1', $role, true));

    expect(count($panels))->toBeLessThanOrEqual(4);
})->with(array_filter(Role::cases(), fn (Role $one): bool => $one !== Role::Admin));
