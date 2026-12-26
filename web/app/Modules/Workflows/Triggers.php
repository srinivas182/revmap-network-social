<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Models\User;
use App\Modules\Messages\Contracts\AlertKind;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;

/** Everything a workflow can start from. A person sees only what their role gets news about. */
final class Triggers
{
    /** News that cannot come while its part of the platform is off. */
    private const NEEDS = ['reward' => 'rewards.on', 'idea' => 'module.ideas', 'group' => 'module.groups', 'sale' => 'module.sellers', 'offer' => 'module.offers', 'early' => 'early.on', 'client' => 'module.clients', 'rent' => 'module.rentals', 'task' => 'module.tasks', 'lead' => 'leads.on', 'chat' => 'inbox.on', 'visit' => 'inspections.on'];

    /** @return array<string, Trigger> */
    public static function all(): array
    {
        static $all = null;

        return $all ??= array_column([
            new Trigger('lead.new', 'Leads and messages', 'A new lead comes in', AlertKind::Lead, '^lead\.\d+\.\d+$', '^New lead', forTeam: true, canAnswer: true),
            new Trigger('lead.again', 'Leads and messages', 'Someone asks again', AlertKind::Lead, '^lead\.\d+\.\d+$', '^Asked again', forTeam: true, canAnswer: true),
            new Trigger('lead.late', 'Leads and messages', 'A lead waits too long', AlertKind::Lead, '^late\.', forTeam: true),
            new Trigger('lead.given', 'Leads and messages', 'A colleague gives you a lead', AlertKind::Lead, '\.given\.'),
            new Trigger('lead.reminder', 'Leads and messages', 'A reminder about a lead comes', AlertKind::Lead, '\.reminder\.'),
            new Trigger('chat.new', 'Leads and messages', 'Someone writes to you', AlertKind::Chat, '^chat\.', canAnswer: true),
            new Trigger('visit.any', 'Visits', 'There is news about a visit', AlertKind::Visit, '^visit\.', forTeam: true),
            new Trigger('visit.off', 'Visits', 'A visit is cancelled', AlertKind::Visit, '^visit\.', 'cancel', forTeam: true),
            new Trigger('visit.after', 'Visits', 'An open home has ended', AlertKind::Visit, '^thanks\.', forTeam: true),
            new Trigger('offer.any', 'Selling and offers', 'There is news about an offer', AlertKind::Offer, forTeam: true),
            new Trigger('sale.ask', 'Selling and offers', 'An owner asks you to sell', AlertKind::Sale, '^seller-ask\.', forTeam: true),
            new Trigger('sale.chosen', 'Selling and offers', 'An owner chooses you', AlertKind::Sale, '^seller-chosen\.', forTeam: true),
            new Trigger('sale.answer', 'Selling and offers', 'An agent answers you', AlertKind::Sale, '^seller-answer\.'),
            new Trigger('home.any', 'Homes', 'There is news about your home', AlertKind::Home, forTeam: true),
            new Trigger('early.new', 'Homes', 'A home fits you, before others see it', AlertKind::Early, '^early\.'),
            new Trigger('client.any', 'Homes', 'Buyers agent and client: something new', AlertKind::Client),
            new Trigger('rent.any', 'Renting', 'There is news about an application', AlertKind::Rent, forTeam: true),
            new Trigger('task.given', 'Tasks and team', 'You get a task', AlertKind::Task, '\.given\.'),
            new Trigger('task.done', 'Tasks and team', 'Someone finishes a task you gave', AlertKind::Task, '\.done\.'),
            new Trigger('task.asked', 'Tasks and team', 'Someone asks about a task', AlertKind::Task, '\.note\.', 'question'),
            new Trigger('team.left', 'Tasks and team', 'Someone leaves the agency', AlertKind::Team, '\.left\.'),
            new Trigger('reward.any', 'Money', 'There is news about your rewards', AlertKind::Reward),
            new Trigger('advert.any', 'Money', 'There is news about your advert', AlertKind::Advert),
            new Trigger('group.any', 'Community', 'There is news about your group', AlertKind::Group),
            new Trigger('idea.any', 'Community', 'There is news about your idea', AlertKind::Idea, '^idea\.'),
            new Trigger('support.any', 'Community', 'SRE answers you', AlertKind::Support),
            new Trigger('work.late', 'My work at SRE', 'Something waits too long', AlertKind::Work, '^work\..*\.[12]$'),
            new Trigger('work.given', 'My work at SRE', 'A colleague gives you work', AlertKind::Work, '^work\..*\.given\.'),
            new Trigger('work.safety', 'My work at SRE', 'There is a security alarm', AlertKind::Work, '^security\.'),
            new Trigger('sre.joined', 'On the platform', 'Someone starts with a new role', area: StaffArea::People),
            new Trigger('sre.live', 'On the platform', 'A home goes live', area: StaffArea::Listings),
            new Trigger('sre.sold', 'On the platform', 'A home is sold', area: StaffArea::Listings),
            new Trigger('sre.paid', 'On the platform', 'Someone buys something', area: StaffArea::Money),
            new Trigger('sre.idea', 'On the platform', 'Someone sends an idea or a problem', area: StaffArea::Ideas),
            new Trigger('time.week', 'By the clock', 'On chosen days of the week', isClock: true),
            new Trigger('time.month', 'By the clock', 'On a day of each month', isClock: true),
        ], null, 'id');
    }

    public function __construct(private readonly Features $features) {}

    /** @return array<string, Trigger> */
    public function for(User $user, RoleContext $role): array
    {
        $kinds = AlertKind::for($role->role);

        return array_filter(self::all(), fn (Trigger $one): bool => match (true) {
            $one->isClock => true,
            $one->area !== null => $role->role === Role::Admin && $role->can($one->area),
            default => in_array($one->kind, $kinds, true) && (! isset(self::NEEDS[$one->kind->value ?? '']) || $this->features->enabled(self::NEEDS[$one->kind->value], $user)),
        });
    }
}
