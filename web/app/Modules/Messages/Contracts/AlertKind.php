<?php

declare(strict_types=1);

namespace App\Modules\Messages\Contracts;

use App\Platform\Roles\Role;

/** What an alert is about. A person chooses for each kind how they hear of it. */
enum AlertKind: string
{
    case Chat = 'chat';
    case Lead = 'lead';
    case Visit = 'visit';
    case Team = 'team';
    case Advert = 'advert';
    case Support = 'support';
    case Home = 'home';
    case Work = 'work';
    case Reward = 'reward';
    case Idea = 'idea';
    case Group = 'group';
    case Sale = 'sale';
    case Offer = 'offer';
    case Early = 'early';
    case Client = 'client';
    case Rent = 'rent';
    case Task = 'task';
    case News = 'news';
    case Flow = 'flow';
    case Review = 'review';
    case Seen = 'seen';
    case Card = 'card';
    case Stay = 'stay';

    public function label(): string
    {
        return match ($this) {
            self::Chat => 'Messages', self::Lead => 'Leads', self::Visit => 'Visits', self::Team => 'My team', self::Advert => 'My adverts', self::Support => 'Help from SRE', self::Home => 'My homes', self::Work => 'My work at SRE', self::Reward => 'My rewards', self::Idea => 'My ideas', self::Group => 'My group', self::Sale => 'Selling a home', self::Offer => 'Offers for a home', self::Early => 'Early Access', self::Client => 'Buyers agent and client', self::Rent => 'Renting a home', self::Task => 'My tasks', self::News => 'News from SRE', self::Flow => 'My workflows', self::Review => 'Reviews', self::Seen => 'Homes I look at', self::Card => 'My Property Card', self::Stay => 'Stays and trips',
        };
    }

    public function about(): string
    {
        return match ($this) {
            self::Chat => 'Someone writes to you, and you have not read it after ten minutes', self::Lead => 'Someone asks about a home or an advert, or waits too long', self::Visit => 'Someone asks for a visit, changes or cancels it',
            self::Team => 'Someone leaves, or you take over their homes', self::Advert => 'Approved, ending soon, or a place is free', self::Support => 'We answered your question', self::Home => 'SRE takes a home off the site, or puts it back', self::Work => 'Something waits too long, or someone gives you a job', self::Reward => 'A reward is ready, or cancelled', self::Idea => 'We plan your idea, it is live, or we say not now', self::Group => 'Another manager asks for your yes, or your group page changes', self::Sale => 'Your seller or agent asks, answers or ends, and SRE checked your papers', self::Offer => 'A new or better offer, more time, and what the seller says', self::Early => 'A home that fits you, before everyone else sees it', self::Client => 'A new home on your list, an answer, or a paper to read', self::Rent => 'An application comes, moves on or gets an answer', self::Task => 'Someone gives you a task, asks about one or finishes it, and what is due today', self::News => 'Tips and news about Social Real Estate, now and then', self::Flow => 'What you asked a workflow to tell you', self::Review => 'Someone reviews you, or answers your review', self::Seen => 'A home you rated gets a lower price, is sold, or comes onto SRE', self::Card => 'A helper added something, and once a year if it is all still right', self::Stay => 'Your stay is live, needs something, or a guest booked',
        };
    }

    /** Everything here follows from something the person did. News does not, so it needs their yes first (Spam Act 2003). */
    public function isAskedFor(): bool
    {
        return $this !== self::News;
    }

    /** A new lead is worth a text. The rest can wait for an email. */
    public function textByDefault(): bool
    {
        return $this === self::Lead;
    }

    /** @return list<self> */
    public static function for(Role $role): array
    {
        return match ($role) {
            Role::Agent, Role::PropertyManager, Role::Agency, Role::Staff => [self::Chat, self::Task, self::Lead, self::Visit, self::Home, self::Sale, self::Offer, self::Card, self::Rent, self::Team, self::Review, self::Reward, self::Idea, self::Flow, self::Support, self::News],
            Role::BuyersAgent => [self::Chat, self::Task, self::Lead, self::Client, self::Seen, self::Offer, self::Review, self::Reward, self::Idea, self::Flow, self::Support, self::News],
            Role::Advertiser => [self::Chat, self::Task, self::Lead, self::Advert, self::Reward, self::Idea, self::Flow, self::Support, self::News],
            Role::Admin => [self::Work, self::Task, self::Idea, self::Flow, self::Support],
            Role::Seller => [self::Chat, self::Task, self::Lead, self::Visit, self::Sale, self::Card, self::Seen, self::Offer, self::Review, self::Reward, self::Idea, self::Flow, self::Support, self::News],
            Role::Guest, Role::Host => [self::Chat, self::Stay, self::Task, self::Review, self::Reward, self::Idea, self::Support, self::News],
            default => [self::Chat, self::Task, self::Seen, self::Card, self::Offer, self::Early, self::Client, self::Rent, self::Group, self::Review, self::Reward, self::Idea, self::Flow, self::Support, self::News],
        };
    }
}
