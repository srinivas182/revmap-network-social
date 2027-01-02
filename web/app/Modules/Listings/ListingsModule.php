<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Listings\Contracts\AgencyListings;
use App\Modules\Listings\Contracts\AgentHomes;
use App\Modules\Listings\Contracts\HomeCounts;
use App\Modules\Listings\Contracts\HomeNews;
use App\Modules\Listings\Contracts\HomeStages;
use App\Modules\Listings\Contracts\HomesToPublish;
use App\Modules\Listings\Contracts\HomeViews;
use App\Modules\Listings\Contracts\ListingIntake;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Listings\Contracts\RentHomes;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Inertia\Inertia;

final class ListingsModule extends Module
{
    public function key(): string
    {
        return 'listings';
    }

    public function name(): string
    {
        return 'Listings';
    }

    public function description(): string
    {
        return 'Homes, land, rural and commercial property, from draft to sold or let.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function skills(): string
    {
        return HomeSkills::class;
    }

    public function menuFor(RoleContext $role): array
    {
        return match (true) {
            $role->role === Role::Admin => [new MenuItem('All listings', '/admin/listings', 'listings', 16, StaffArea::Listings)],
            in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager], true) => [new MenuItem('My listings', '/listings', 'listings', 15, permission: Permission::Listings), ...(app(Features::class)->enabled('billing.on', auth()->user()) ? [new MenuItem('Package cost', '/publish/cost', 'money', 16, permission: Permission::Listings)] : [])],
            default => [],
        };
    }

    public function bindings(): array
    {
        return [HomeCounts::class => PostcodeCounts::class, OpenTimes::class => Times::class, ListingIntake::class => Listings::class, AgencyListings::class => AgencyHomes::class, PublicHomes::class => OpenHomes::class, HomeStages::class => Stages::class, HomesToPublish::class => Waiting::class, OwnerHomes::class => SellerHomes::class, HomeViews::class => Views::class, RentHomes::class => Lets::class, HomeNews::class => News::class, AgentHomes::class => HomesOfAgent::class];
    }

    public function listeners(): array
    {
        return ['billing.paid' => [OnPaid::class], 'people.role-changed' => [OnRoleChanged::class], 'reward.bonus' => [OnBonus::class]];
    }

    public function today(): string
    {
        return ListingsToday::class;
    }

    public function overview(): string
    {
        return ListingsOverview::class;
    }

    public function features(): array
    {
        return [new Feature('listings.helper', 'Numbers and posts for a home', 'Shows an agent how each home does, what to do next, and drafts a post to copy.'), new Feature('listings.photo-rooms', 'AI names the rooms on photos', 'After an agent sends photos, AI says which room each one shows, and suggests a line for it. The agent can change both. SRE pays, within the limit for free help.'), new Feature('listings.reports', 'Report a home', 'Shows a link on each home, so anyone can say that something is wrong.')];
    }

    public function settings(): array
    {
        return [new SettingDefinition('listings.guide-needed', 'Victoria: a home for sale needs a price guide', 'On: an agent adds the Statement of Information as a PDF before a home goes live. Owners who sell alone, rentals and homes from a CRM do not wait for it. In other states it is a choice.', 'boolean', true),
            new SettingDefinition('listings.by-agency', 'Agencies can add listings', 'On: the owner and the office of an agency add a listing, and choose the agent it belongs to. Off: only agents add listings, as on the old website. The agency still sees them all.', 'boolean', true), new SettingDefinition('listings.photos', 'Photos that a property needs', 'Before it can go live. The page shows one large photo and three beside it. A home from a CRM needs one.', 'integer', 4, ['min:1', 'max:20'], normal: [1, 6]), new SettingDefinition('listings.report-hours', 'Look at a reported home within this many hours', 'People may pay for a home that is not real.', 'integer', 12, ['min:1', 'max:72'])];
    }

    public function answers(): string
    {
        return HomeAnswers::class;
    }

    public function finds(): string
    {
        return ListingsFinds::class;
    }

    public function work(): string
    {
        return ListingsWork::class;
    }

    public function boot(): void
    {
        Inertia::share('reports', fn (): bool => app(Features::class)->enabled('listings.reports', auth()->user()));
    }

    public function figures(): string
    {
        return ListingsFigures::class;
    }

    public function region(): string
    {
        return ListingsRegion::class;
    }

    public function samples(): string
    {
        return ListingsSamples::class;
    }
}
