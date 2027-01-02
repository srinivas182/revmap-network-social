<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Offers\Contracts\HomeOffers;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;

final readonly class OnPage implements HomeOffers
{
    public function __construct(private View $view, private Features $features, private Settings $settings, private OpenTimes $homes) {}

    /** Open only with the name of a lawyer. */
    public function isOpen(?User $user = null): bool
    {
        return $this->features->enabled('module.offers', $user) && filled($this->settings->get('offers.advice'));
    }

    public function of(int $listingId, ?int $userId): ?array
    {
        $round = $this->isOpen() ? Round::query()->where('listing_id', $listingId)->whereIn('status', ['open', 'agreed'])->first() : null;

        if ($round === null) {
            return null;
        }

        $mine = $userId === null ? null : $round->offers()->where('user_id', $userId)->first();

        $others = $this->view->others($round, $mine !== null);

        return ['round' => $round->id, 'chosen' => $round->status === 'agreed', 'endsAt' => $round->ends_at->toIso8601String(), 'now' => now()->toIso8601String(), 'takes' => $round->takesOffers(), 'startsAt' => $round->isSoon() ? $round->starts_at?->toIso8601String() : null, 'label' => Options::of($round)->label, 'waits' => $round->options['starts'] ?? null, 'zone' => $this->homes->home($listingId)->zone ?? 'Australia/Melbourne', ...$others, 'hasClock' => $others['clock'], 'endless' => $round->isEndless(), 'paused' => $round->pausedFor(), 'watchOnly' => $round->isWatchOnly(), 'price' => $this->homes->home($listingId)->price ?? '', 'activity' => $this->view->activity($round, $userId, $mine !== null), 'registered' => $userId !== null && DB::table('offer_buyers')->where(['round_id' => $round->id, 'user_id' => $userId])->exists(), 'mine' => $mine?->status, 'isMine' => $mine !== null];
    }

    public function winner(int $listingId): ?array
    {
        $chosen = Round::query()->where('listing_id', $listingId)->whereIn('status', ['agreed', 'done'])->whereNotNull('chosen_id')->latest('id')->value('chosen_id');
        $offer = $chosen === null ? null : Offer::query()->with('versions')->whereKey((int) $chosen)->first();

        return $offer?->lead_id === null ? null : ['lead' => (int) $offer->lead_id, 'price' => $offer->now()->price];
    }

    public function among(array $listingIds): array
    {
        return $listingIds === [] || ! $this->isOpen() ? [] : Round::query()->whereIn('listing_id', $listingIds)->where('status', 'open')->get()->filter(fn (Round $one): bool => $one->takesOffers())->mapWithKeys(fn (Round $one): array => [$one->listing_id => $one->id])->all();
    }

    public function clocks(array $listingIds): array
    {
        return $listingIds === [] || ! $this->isOpen() ? [] : Round::query()->whereIn('listing_id', $listingIds)->where(['status' => 'open', 'has_clock' => true])->get()
            ->filter(fn (Round $one): bool => $one->takesOffers() && ! $one->isEndless() && ! $one->waits() && $one->pausedFor() === null && in_array('clock', Options::of($one)->public, true))
            ->mapWithKeys(fn (Round $one): array => [$one->listing_id => $one->ends_at->toIso8601String()])->all();
    }
}
