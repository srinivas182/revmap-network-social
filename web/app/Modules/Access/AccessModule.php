<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Platform\Modules\Module;

/** Staff sign-in. Sprint 2 adds members, codes, two-step sign-in and roles. */
final class AccessModule extends Module
{
    public function key(): string
    {
        return 'access';
    }

    public function name(): string
    {
        return 'Sign-in';
    }

    public function description(): string
    {
        return 'Lets SRE staff into Admin.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function commands(): array
    {
        return [AddStaff::class];
    }
}
