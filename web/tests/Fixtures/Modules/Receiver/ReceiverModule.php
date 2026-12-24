<?php

declare(strict_types=1);

namespace Tests\Fixtures\Modules\Receiver;

use App\Platform\Features\Feature;
use App\Platform\Modules\Module;

final class ReceiverModule extends Module
{
    public function key(): string
    {
        return 'receiver';
    }

    public function name(): string
    {
        return 'Receiver';
    }

    public function description(): string
    {
        return 'Receives an event in tests.';
    }

    public function features(): array
    {
        return [new Feature('receiver.extra', 'Extra', 'A part of the module.')];
    }

    public function listeners(): array
    {
        return ['home.sold' => [CountSales::class]];
    }
}
