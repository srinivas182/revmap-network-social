<?php

declare(strict_types=1);

namespace Tests\Fixtures\Modules\Sender;

use App\Platform\Modules\Module;

final class SenderModule extends Module
{
    public function key(): string
    {
        return 'sender';
    }

    public function name(): string
    {
        return 'Sender';
    }

    public function description(): string
    {
        return 'Sends an event in tests.';
    }

    public function isCore(): bool
    {
        return true;
    }
}
