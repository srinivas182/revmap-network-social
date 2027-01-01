<?php

declare(strict_types=1);

namespace App\Platform\Roles;

use App\Platform\Features\Features;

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
    case Guest = 'guest';
    case Host = 'host';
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
            self::Guest => 'Guest',
            self::Host => 'Stay owner',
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
            self::Guest => 'Find a place for a holiday, and book with its owner.',
            self::Host => 'Show your holiday home, and let guests book with you.',
            self::Admin => 'Run the platform.',
        };
    }

    /** @return list<string> what this role lets a person do, in a few words each */
    public function can(): array
    {
        return match ($this) {
            self::Buyer => ['Save homes and searches', 'Book visits and ask agents', 'Make an offer'],
            self::Seller => ['See who looks at your home', 'Compare agents and choose one', 'Pick a group that your sale helps'],
            self::Socialiser => ['Share homes with your own link', 'See who came and what you earned', 'Move the money to your bank'],
            self::Community => ['Have a page for your group', 'Earn from homes that sell', 'Pay it to the bank of the group'],
            self::Agent => ['List homes and take leads', 'Run visits and offers', 'Have your own public page'],
            self::Agency => ['Run homes, leads and your team', 'Connect your CRM', 'See the results of everyone'],
            self::Staff => ['Help with homes and leads', 'Do what the owner lets you do'],
            self::BuyersAgent => ['Search for your clients', 'Send picks and hear what they think', 'Have your own public page'],
            self::PropertyManager => ['List rentals and run visits', 'Choose from applications', 'Have your own public page'],
            self::Advertiser => ['Advertise in the suburbs you choose', 'Get leads that nobody else gets', 'See what each advert brings'],
            self::Guest => ['Find a stay for your dates', 'Keep your trips in one place', 'Write a review after your stay'],
            self::Host => ['Show one home or many', 'Guests book and pay with you', 'See how many people came to your site'],
            self::Admin => ['Run the platform'],
        };
    }

    /** @return list<self> what people in this role often want next */
    public function next(): array
    {
        return match ($this) {
            self::Buyer => [self::Seller, self::Socialiser],
            self::Seller => [self::Buyer, self::Socialiser],
            self::Socialiser => [self::Community, self::Seller],
            self::Community => [self::Socialiser, self::Advertiser],
            self::Agent, self::Agency, self::Staff => [self::PropertyManager, self::Seller, self::Socialiser],
            self::BuyersAgent, self::PropertyManager => [self::Agent, self::Seller],
            self::Advertiser => [self::Community, self::Seller],
            self::Guest => [self::Host, self::Buyer],
            self::Host => [self::Guest, self::Seller],
            self::Admin => [],
        };
    }

    /** @return list<self> roles a person may choose for themselves */
    public static function open(): array
    {
        return [
            ...(app(Features::class)->enabled('module.stays', auth()->user()) ? [self::Guest, self::Host] : []),
            self::Buyer, self::Seller, self::Socialiser, self::Community, self::Agent,
            self::Agency, self::BuyersAgent, self::PropertyManager, self::Advertiser,
        ];
    }

    /**
     * Someone who came for a holiday sees stays, and nothing of buying, selling or agents.
     *
     * @return list<string>|null the first parts of the pages in the menu, or null for all that the modules give
     */
    public function onlyPages(): ?array
    {
        $own = ['messages', 'profile', 'help', 'ideas', 'account', 'roles'];

        return match ($this) {
            self::Guest => ['trips', ...$own],
            self::Host => ['host', 'mail', 'contacts', 'tasks', 'billing', 'network', 'share', 'wallet', 'rewards', ...$own],
            default => null,
        };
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
