<?php

declare(strict_types=1);

namespace App\Modules\Moments;

use App\Models\User;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\Listings\Contracts\HomeNews;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;

/** Sees what is worth a congratulation, and tells each person once. */
final readonly class Finder
{
    public function __construct(private HomeNews $news, private HomeOwners $owners, private LeadFacts $leads, private ShareTrail $trail, private HomeLists $lists, private GroupAccounts $groups, private PublicHomes $homes, private Settings $settings, private Features $features) {}

    public function isOn(): bool
    {
        return $this->features->audience('module.moments') !== Audience::Off;
    }

    /** A home moved on. */
    public function moved(int $home, string $status): void
    {
        $who = $this->news->who($home);

        if ($who === null || ! $this->isOn()) {
            return;
        }

        if (in_array($status, ['sold', 'let'], true)) {
            $this->ended($home, $status === 'let' ? Kind::Leased : Kind::Sold, $who['agent']);
        } elseif ($status === 'active' && $who['publishedAt']?->gte(now()->subDays(2))) {
            $this->both($home, Kind::Listed, $who['agent']);
        }
    }

    /** The agent says who bought it, or takes that back. */
    public function bought(int $home, bool $isWon): void
    {
        if (! $this->isOn()) {
            return;
        }

        $buyers = $this->leads->buyers($home);

        if (! $isWon) {
            Moment::query()->where(['listing_id' => $home, 'kind' => Kind::Bought->value])->whereNotIn('user_id', $buyers)->delete();
            Moment::query()->where(['listing_id' => $home, 'kind' => Kind::Brought->value])->whereNotIn('user_id', $this->sharers($home))->delete();
        }

        $home !== 0 && in_array($this->homes->find($home)?->market, ['sold', 'let'], true) && $this->people($home, $buyers);
    }

    /** Once in the morning. */
    public function day(): int
    {
        if (! $this->isOn()) {
            return 0;
        }

        $was = Moment::query()->count();

        foreach ($this->news->firstOpen() as $home) {
            $this->both($home, Kind::Open, $this->news->who($home)['agent'] ?? null);
        }

        foreach ($this->news->auctions() as $home) {
            $this->both($home, Kind::Auction, $this->news->who($home)['agent'] ?? null, key: "auction.{$home}.".today()->toDateString());
        }

        $least = (int) $this->settings->get('moments.saves');

        foreach ($this->lists->loved($least) as $home) {
            in_array($this->homes->find($home)?->market, ['buy', 'rent'], true) && $this->both($home, Kind::Saves, $this->news->who($home)['agent'] ?? null, ['saves' => $least], "saves.{$home}");
        }

        foreach ($this->groups->reached() as $group) {
            foreach ($group['managers'] as $user) {
                $this->tell($user, Kind::Goal, 'manager', "goal.{$group['id']}.{$group['goal']}", null, ['name' => $group['name'], 'slug' => $group['slug'], 'goal' => $group['goal'], 'picture' => $group['picture']]);
            }
        }

        CarbonImmutable::now('Australia/Melbourne')->day === 1 && $this->month();

        return Moment::query()->count() - $was;
    }

    /** What each agent did last month. Nobody hears about a month with nothing in it. */
    public function month(): void
    {
        $from = CarbonImmutable::now('Australia/Melbourne')->subMonthNoOverflow()->startOfMonth();

        foreach ($this->news->agents($from, $from->endOfMonth()) as $agent => $numbers) {
            if ($numbers['sold'] + $numbers['let'] > 0) {
                $this->tell($agent, Kind::Month, 'agent', "month.{$from->format('Y-m')}", null, [...$numbers, 'month' => $from->format('F Y'), 'homes' => $this->news->done($agent, $from, $from->endOfMonth())]);
            }
        }
    }

    private function ended(int $home, Kind $kind, ?int $agent): void
    {
        $this->both($home, $kind, $agent);
        $this->people($home, $this->leads->buyers($home));
    }

    /** @param list<int> $buyers */
    private function people(int $home, array $buyers): void
    {
        foreach ($buyers as $user) {
            $this->tell($user, Kind::Bought, 'buyer', "bought.{$home}", $home);
        }

        foreach ($this->sharers($home) as $user) {
            in_array($user, $buyers, true) || $this->tell($user, Kind::Brought, 'sharer', "brought.{$home}", $home);
        }
    }

    /** @return list<int> whose links the buyer opened */
    private function sharers(int $home): array
    {
        $all = [];
        $won = $this->leads->won($home);

        foreach ($won === [] ? [] : $this->trail->forHome($home) as $one) {
            if (in_array($one->person, $won, true)) {
                foreach ($one->shares as $share) {
                    $share['own'] || $all[$share['user']] = true;
                }
            }
        }

        // The account of a group is not a person.
        return $all === [] ? [] : array_values(User::query()->whereKey(array_keys($all))->where('is_group', false)->whereNull('closes_at')->pluck('id')->all());
    }

    /**
     * The agent and the people who sell it.
     *
     * @param  array<string, mixed>  $data
     */
    private function both(int $home, Kind $kind, ?int $agent, array $data = [], ?string $key = null): void
    {
        $key ??= "{$kind->value}.{$home}";
        $sellers = $this->owners->of($home);
        $agent !== null && ! in_array($agent, $sellers, true) && $this->tell($agent, $kind, 'agent', $key, $home, $data);

        foreach ($sellers as $user) {
            $this->tell($user, $kind, 'seller', $key, $home, $data);
        }
    }

    /** @param array<string, mixed> $data */
    private function tell(int $user, Kind $kind, string $part, string $key, ?int $home, array $data = []): void
    {
        $person = User::query()->find($user);

        if ($person === null || $person->suspended_at !== null || $person->closes_at !== null || ! $this->features->enabled('module.moments', $person) || in_array($kind->value, Choices::off($user), true)) {
            return;
        }

        // A CRM that brings 300 homes in one night is not 300 congratulations.
        if (Moment::query()->where(['user_id' => $user, 'kind' => $kind->value])->where('created_at', '>=', now()->subDay())->count() >= (int) $this->settings->get('moments.day')) {
            return;
        }

        Moment::query()->insertOrIgnore(['user_id' => $user, 'kind' => $kind->value, 'part' => $part, 'key' => $key, 'listing_id' => $home, 'data' => json_encode((object) $data), 'created_at' => now()]);
    }
}
