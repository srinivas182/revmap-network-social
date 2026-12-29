<?php

declare(strict_types=1);

namespace App\Platform\Roles;

/** What an agency may let each person on its team do. The owner can do everything. */
enum Permission: string
{
    case Listings = 'listings';
    case Crm = 'crm';
    case Leads = 'leads';
    case Offers = 'offers';
    case Inspections = 'inspections';
    case Messages = 'messages';
    case Reports = 'reports';
    case Team = 'team';
    /** Pays for the package of a home. The money is the agency's, unless this person pays for themselves. */
    case Publish = 'publish';
    case Billing = 'billing';

    public function label(): string
    {
        return match ($this) {
            self::Listings => 'Add and change listings',
            self::Crm => 'See the CRM feed',
            self::Leads => 'See and assign leads',
            self::Offers => 'See offers',
            self::Inspections => 'Manage inspections',
            self::Messages => 'Reply to messages',
            self::Reports => 'See reports',
            self::Team => 'Invite and remove people',
            self::Publish => 'Pay for a package, so a home goes live',
            self::Billing => 'Buy packages and see invoices',
        };
    }

    /** @return list<self> a safe start for a new person */
    public static function usual(Role $role): array
    {
        return match ($role) {
            Role::Agent => [self::Listings, self::Crm, self::Leads, self::Offers, self::Inspections, self::Messages, self::Reports, self::Publish],
            Role::PropertyManager => [self::Listings, self::Crm, self::Leads, self::Inspections, self::Messages, self::Reports, self::Publish],
            default => [self::Listings, self::Inspections, self::Messages],
        };
    }
}
