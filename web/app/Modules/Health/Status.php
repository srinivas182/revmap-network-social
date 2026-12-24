<?php

declare(strict_types=1);

namespace App\Modules\Health;

enum Status: string
{
    case Ok = 'ok';
    case Warn = 'warn';
    case Down = 'down';

    /** @param list<self> $statuses */
    public static function worst(array $statuses): self
    {
        return match (true) {
            in_array(self::Down, $statuses, true) => self::Down,
            in_array(self::Warn, $statuses, true) => self::Warn,
            default => self::Ok,
        };
    }
}
