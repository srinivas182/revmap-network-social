<?php

declare(strict_types=1);

namespace App\Modules\Scale;

enum Kind: string
{
    case Speed = 'speed';
    case Visitors = 'visitors';
    case Restore = 'restore';
    case Standby = 'standby';

    public function label(): string
    {
        return match ($this) {
            self::Speed => 'Speed of search and feeds',
            self::Visitors => 'Many people at once',
            self::Restore => 'Restore from a backup',
            self::Standby => 'Switch to the second database',
        };
    }
}
