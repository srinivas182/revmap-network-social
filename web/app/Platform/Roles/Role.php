<?php

declare(strict_types=1);

namespace App\Platform\Roles;

/** Every way a person can use Social Real Estate. One account may hold several. */
enum Role: string
{
    case Buyer = 'buyer';
    case Seller = 'seller';
    case Socialiser = 'socialiser';
    case Community = 'community';
    case Agent = 'agent';
    case Agency = 'agency';
    case Staff = 'staff';
    case BuyersAgent = 'buyers-agent';
    case PropertyManager = 'property-manager';
    case Advertiser = 'advertiser';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Buyer => 'Member',
            self::Seller => 'Seller',
            self::Socialiser => 'Socialiser',
            self::Community => 'Community group',
            self::Agent => 'Agent',
            self::Agency => 'Agency owner',
            self::Staff => 'Agency staff',
            self::BuyersAgent => 'Buyers agent',
            self::PropertyManager => 'Property manager',
            self::Advertiser => 'Local advertiser',
            self::Admin => 'SRE Admin',
        };
    }

    public function purpose(): string
    {
        return match ($this) {
            self::Buyer => 'Find a home to buy or rent, save it and book a visit.',
            self::Seller => 'Sell your home, alone or with an agent.',
            self::Socialiser => 'Share homes with people you know and earn.',
            self::Community => 'Raise money for your club, school or charity.',
            self::Agent => 'List homes, get leads and reply faster.',
            self::Agency => 'Bring your agency, your team and your CRM.',
            self::Staff => 'Help your agency with listings and leads.',
            self::BuyersAgent => 'Find homes for your clients.',
            self::PropertyManager => 'Fill rentals and manage applications.',
            self::Advertiser => 'Show your business to people who are moving nearby.',
            self::Admin => 'Run the platform.',
        };
    }

    /** @return list<self> roles a person may choose for themselves */
    public static function open(): array
    {
        return [
            self::Buyer, self::Seller, self::Socialiser, self::Community, self::Agent,
            self::Agency, self::BuyersAgent, self::PropertyManager, self::Advertiser,
        ];
    }

    /** A person at SRE checks these before they can publish, invite or withdraw. */
    public function needsApproval(): bool
    {
        return $this->needsAbn() || $this === self::Staff;
    }

    public function needsAbn(): bool
    {
        return in_array($this, [self::Community, self::Agent, self::Agency, self::BuyersAgent, self::PropertyManager, self::Advertiser], true);
    }

    public function needsLicence(): bool
    {
        return in_array($this, [self::Agent, self::Agency, self::BuyersAgent, self::PropertyManager], true);
    }

    /** These handle other people's homes, details or money, so a second step protects them. */
    public function needsTwoSteps(): bool
    {
        return in_array($this, [self::Community, self::Agent, self::Agency, self::Staff, self::BuyersAgent, self::PropertyManager, self::Admin], true);
    }
}
