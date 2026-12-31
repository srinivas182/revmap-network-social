<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Models\User;
use App\Modules\Boosts\Contracts\EarlyHomes;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;

final readonly class Window implements EarlyHomes
{
    public function __construct(private PublicHomes $homes, private Early $early, private PlaceFinder $places, private Settings $settings, private Friends $friends, private Features $features, private Door $door) {}

    public function closed(int $listingId): ?array
    {
        $home = $this->early->isOn() ? $this->homes->early($listingId) : null;
        $phase = $home === null ? null : Phase::query()->find($listingId);

        // The suburb and the day, and never the street, the price or a photo.
        return $home === null || $phase === null ? null : ['suburb' => $home->suburb, 'opens' => $phase->early_until->toIso8601String(), 'members' => $phase->step() === 'agents' ? $phase->agents_until?->toIso8601String() : null, 'slug' => $this->places->slug($home->suburb, $home->state, $home->postcode), 'beds' => $phase->is_teased ? $home->beds : null];
    }

    public function hasKey(?User $user): bool
    {
        return $user !== null && (Door::isMember($user->id) || $this->door->isPro($user));
    }

    public function soon(?User $user, array $places = [], int $most = 6): array
    {
        if (! $this->early->isOn($user)) {
            return [];
        }

        $phases = Phase::query()->where('early_until', '>', now())->orderBy('early_until')->limit(200)->get()->keyBy('listing_id');
        $mine = $phases->isEmpty() ? [] : $this->open($user);
        $homes = $phases->isEmpty() ? [] : array_filter($this->homes->allEarly(500), fn (PublicHome $one): bool => ($phases->get($one->id)?->is_teased === true || in_array($one->id, $mine, true)) && ($places === [] || in_array($this->places->slug($one->suburb, $one->state, $one->postcode), $places, true)));
        $all = array_map(fn (PublicHome $one): array => ['id' => in_array($one->id, $mine, true) ? $one->id : null, 'suburb' => $one->suburb, 'state' => $one->state, 'beds' => $one->beds, 'opens' => (string) $phases->get($one->id)?->early_until->toIso8601String()], $homes);
        usort($all, fn (array $a, array $b): int => $a['opens'] <=> $b['opens']);

        return array_slice($all, 0, $most);
    }

    public function open(?User $user): array
    {
        return $user === null || ! $this->early->isOn($user) ? [] : $this->door->open($user);
    }

    public function days(array $listingIds): array
    {
        return Phase::query()->findMany($listingIds)->mapWithKeys(fn (Phase $one): array => [$one->listing_id => ['opens' => $one->early_until->toIso8601String(), 'members' => $one->step() === 'agents' ? $one->agents_until?->toIso8601String() : null]])->all();
    }

    public function opens(int $listingId): ?string
    {
        return Phase::query()->find($listingId)?->early_until->toIso8601String();
    }

    public function plan(array $listingIds, int $agents, int $members, int $soon, bool $isTeased = false): void
    {
        foreach ($listingIds as $id) {
            DB::table('home_phase_plans')->updateOrInsert(['listing_id' => $id], ['agent_days' => $agents, 'is_teased' => $isTeased, 'early_days' => $members, 'soon_days' => $soon, 'created_at' => now()]);
        }
    }

    public function guest(int $listingId, ?User $user): array
    {
        $may = $user !== null && $this->friends->mayInvite($user, $listingId);
        // The clock where the home is does not matter here: HQ reads it, and one clock is easier to compare.
        $mark = $user !== null && $this->features->enabled('early.mark', $user) ? 'SRE member '.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT).'  '.now('Australia/Melbourne')->format('j M Y, g:i a') : null;

        return ['invite' => $may, 'left' => $may ? $this->friends->left($user) : 0, 'mark' => $mark];
    }

    public function usual(): array
    {
        return ['agents' => (int) $this->settings->get('early.agent-days'), 'all' => (int) $this->settings->get('early.campaign-days'), 'early' => (int) $this->settings->get('early.days'), 'soon' => (int) $this->settings->get('early.soon-days')];
    }
}
