<?php

declare(strict_types=1);

namespace App\Modules\Shield\Contracts;

/** What the security log keeps. */
enum Sign: string
{
    case Wrong = 'wrong';
    case Blocked = 'blocked';
    case NewDevice = 'new-device';
    case NewPlace = 'new-place';
    case NotMe = 'not-me';
    case Leaked = 'leaked';
    case BadFile = 'bad-file';
    case NoCheck = 'no-check';

    public function label(): string
    {
        return match ($this) {
            self::Wrong => 'Wrong code or password', self::Blocked => 'Try stopped', self::NewDevice => 'New device', self::NewPlace => 'New country', self::NotMe => 'Said "Not me"', self::Leaked => 'Leaked password refused', self::BadFile => 'Virus stopped', self::NoCheck => 'Virus check did not answer',
        };
    }
}
