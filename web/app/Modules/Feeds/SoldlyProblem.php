<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use RuntimeException;

/** Why Soldly did not give what we asked. The person sees plain words, and each kind has its own next step. */
final class SoldlyProblem extends RuntimeException
{
    public const ENDED = 'ended';

    public const PAUSED = 'paused';

    public const BUSY = 'busy';

    public const DOWN = 'down';

    public const EXPIRED = 'expired';

    public function __construct(public readonly string $kind, string $message = '', public readonly int $wait = 60)
    {
        parent::__construct($message === '' ? "Soldly: {$kind}" : $message);
    }
}
