<?php

declare(strict_types=1);

namespace App\Platform\Features;

/** Who can see a feature. Each step includes the ones before it. "Only these" is a list of its own: roles, agencies and people. */
enum Audience: string
{
    case Off = 'off';
    case Team = 'team';
    case Pilot = 'pilot';
    case Chosen = 'chosen';
    case Everyone = 'everyone';

    public function label(): string
    {
        return match ($this) {
            self::Off => 'Off',
            self::Team => 'SRE team',
            self::Pilot => 'Pilot agencies',
            self::Chosen => 'Only these',
            self::Everyone => 'Everyone',
        };
    }

    public function includes(?FeatureSubject $subject): bool
    {
        return match ($this) {
            self::Off => false,
            self::Team => $subject?->isTeam() ?? false,
            self::Pilot => $subject !== null && ($subject->isTeam() || $subject->isPilot()),
            // Who is on the list is looked up in Features. The team can always try it.
            self::Chosen => $subject?->isTeam() ?? false,
            self::Everyone => true,
        };
    }
}
