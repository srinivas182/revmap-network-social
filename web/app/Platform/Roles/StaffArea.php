<?php

declare(strict_types=1);

namespace App\Platform\Roles;

/** Parts of Admin. A person with no list saved may open every part. */
enum StaffArea: string
{
    case People = 'people';
    case Approvals = 'approvals';
    case Support = 'support';
    case Ideas = 'ideas';
    case Listings = 'listings';
    case Feeds = 'feeds';
    case Adverts = 'adverts';
    case Money = 'money';
    case Pages = 'pages';
    case Assistant = 'assistant';
    case Integrations = 'integrations';
    case Switches = 'switches';
    case Health = 'health';
    case Backups = 'backups';
    case Security = 'security';
    case Activity = 'activity';
    case Team = 'team';

    public function label(): string
    {
        return match ($this) {
            self::People => 'People and agencies',
            self::Approvals => 'Approvals',
            self::Support => 'Help desk and reports',
            self::Ideas => 'Ideas and issues',
            self::Listings => 'Listings',
            self::Feeds => 'CRM feeds',
            self::Adverts => 'Adverts',
            self::Money => 'Money and packages',
            self::Pages => 'Website pages',
            self::Assistant => 'AI and credits',
            self::Integrations => 'Integrations',
            self::Switches => 'Switches and settings',
            self::Health => 'Platform health',
            self::Backups => 'Backups',
            self::Security => 'Security',
            self::Activity => 'Activity history',
            self::Team => 'SRE team',
        };
    }
}
