<?php

declare(strict_types=1);

namespace App\Platform\Roles;

/** Parts of Admin. A person with no list saved may open every part. */
enum StaffArea: string
{
    case People = 'people';
    case Approvals = 'approvals';
    case Integrations = 'integrations';
    case Switches = 'switches';
    case Health = 'health';
    case Backups = 'backups';
    case Activity = 'activity';
    case Team = 'team';

    public function label(): string
    {
        return match ($this) {
            self::People => 'People and agencies',
            self::Approvals => 'Approvals',
            self::Integrations => 'Integrations',
            self::Switches => 'Switches and settings',
            self::Health => 'Platform health',
            self::Backups => 'Backups',
            self::Activity => 'Activity history',
            self::Team => 'SRE team',
        };
    }
}
