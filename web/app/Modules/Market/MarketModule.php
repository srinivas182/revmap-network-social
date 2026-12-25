<?php

declare(strict_types=1);

namespace App\Modules\Market;

use App\Modules\Market\Contracts\PriceRange;
use App\Modules\Market\Contracts\SuburbFacts;
use App\Platform\Features\Feature;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class MarketModule extends Module
{
    public function key(): string
    {
        return 'market';
    }

    public function name(): string
    {
        return 'Prices and sales';
    }

    public function description(): string
    {
        return 'Suburb prices and rents from official files, and a price range from sales that anyone can check.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function features(): array
    {
        return [
            new Feature('market.prices', 'Prices on suburb pages', 'Middle prices, rents and sales over time, each with its source and date. Needs a file under Sales data.'),
            new Feature('market.range', 'Price range', 'A range from homes that sold, with every sale it used. A lawyer reads the words first. It is not a valuation.'),
        ];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('market.least-sales', 'Sales we need for a price range', 'With fewer, we say so and give no range.', 'integer', 5, ['min:3', 'max:20'], normal: [5, 8]),
            new SettingDefinition('market.months', 'Months of sales we look at first', 'When there are too few, we look back twice as long.', 'integer', 12, ['min:3', 'max:24'], normal: [6, 12]),
            new SettingDefinition('market.widest', 'Widest range we show, in % of the middle', 'Wider than this helps nobody, so we say so.', 'integer', 60, ['min:20', 'max:200'], normal: [40, 70]),
            new SettingDefinition('market.least-close', 'How often we must be within 15%, of 100 homes', 'A state shows ranges only when our own test reaches this.', 'integer', 60, ['min:0', 'max:100'], normal: [60, 85]),
        ];
    }

    public function menu(): array
    {
        return [new MenuItem('Sales data', '/admin/market', 'market', 26, StaffArea::Listings)];
    }

    public function bindings(): array
    {
        return [SuburbFacts::class => SuburbPrices::class, PriceRange::class => Asked::class];
    }

    public function listeners(): array
    {
        return ['listing.changed' => [OnListingChanged::class]];
    }

    public function work(): string
    {
        return MarketWork::class;
    }

    public function commands(): array
    {
        return [MarketClock::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('market:clock')->weeklyOn(1, '03:20')->withoutOverlapping(600)->onOneServer();
    }

    public function region(): string
    {
        return MarketRegion::class;
    }
}
