<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Modules\Search\Contracts\TopPlaces;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/** The paid places in search. */
final readonly class Stage implements TopPlaces
{
    public function __construct(private Features $features, private Settings $settings, private Raises $raises) {}

    public function most(): int
    {
        return $this->raises->isOn() ? PHP_INT_MAX : (int) $this->settings->get('boosts.top');
    }

    public function boosted(): array
    {
        if (! $this->features->enabled('boosts.on')) {
            return [];
        }

        // The highest percent stands first, Featured or not (Wes, 2 January 2027).
        if ($this->raises->isOn()) {
            return $this->raises->order();
        }

        // By the day: who paid more stands first. The same price takes turns, by the hour.
        $hour = now()->format('YmdH');

        return array_values(Boost::live()->where('kind', 'boost')->limit(5000)->get(['listing_id', 'paid'])->sortBy(fn (Boost $one): array => [-$one->paid, crc32("{$one->listing_id}.{$hour}")])->pluck('listing_id')->unique()->all());
    }

    public function raised(): array
    {
        return $this->features->enabled('boosts.on') && $this->raises->isOn() ? $this->raises->latest() : [];
    }

    public function risen(array $ids): array
    {
        return $this->features->enabled('boosts.on') && $this->raises->isOn() ? $this->raises->featured($ids) : [];
    }

    public function featured(): array
    {
        if (! $this->features->enabled('boosts.on')) {
            return [];
        }

        $day = today()->toDateString();

        return array_values(Boost::live()->where('kind', 'featured')->leftJoin('boost_shows', fn (JoinClause $join) => $join->on('boost_shows.boost_id', '=', 'boosts.id')->where('day', $day))->orderByRaw('coalesce(shown, 0)')->orderBy('boosts.id')->limit(5000)->pluck('listing_id')->unique()->all());
    }

    public function shown(array $boosted, ?int $featured): void
    {
        $ids = [...($boosted === [] ? [] : Boost::live()->where('kind', 'boost')->whereIn('listing_id', $boosted)->pluck('id')->all()), ...($featured === null ? [] : Boost::live()->where(['kind' => 'featured', 'listing_id' => $featured])->limit(1)->pluck('id')->all())];

        foreach ($ids as $id) {
            DB::statement('insert into boost_shows (boost_id, day, shown) values (?, ?, 1) on conflict (boost_id, day) do update set shown = boost_shows.shown + 1', [$id, today()->toDateString()]);
        }
    }
}
