<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

/** Where an idea is. The person who sent it sees the same word as SRE. */
enum Step: string
{
    case New = 'new';
    case Looking = 'looking';
    case Planned = 'planned';
    case Building = 'building';
    case Checking = 'checking';
    case Live = 'live';
    case NotNow = 'notnow';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New', self::Looking => 'Looking', self::Planned => 'Planned', self::Building => 'Building', self::Checking => 'Last check', self::Live => 'Live', self::NotNow => 'Not now',
        };
    }

    /** Worth an alert. The small steps are only shown. */
    public function isNews(): bool
    {
        return in_array($this, [self::Planned, self::NotNow], true);
    }

    public function isOver(): bool
    {
        return in_array($this, [self::Live, self::NotNow], true);
    }
}
