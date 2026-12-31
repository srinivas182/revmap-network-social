<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Modules\Search\Contracts\HomeFolders;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Search\Contracts\HomeMatcher;
use App\Modules\Search\Contracts\SearchEngine;
use App\Modules\Search\Contracts\SharedFolders;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class SearchModule extends Module
{
    public function key(): string
    {
        return 'search';
    }

    public function name(): string
    {
        return 'Search and map';
    }

    public function description(): string
    {
        return 'Finds homes by filters, map or plain words, and tells people about new ones.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function features(): array
    {
        return [
            new Feature('search.site', 'Search page', 'The public search page and saved homes.'),
            new Feature('search.map', 'Map', 'Homes on a map. Needs a map switched on in Integrations.'),
            new Feature('search.plain-words', 'Plain-word search', 'People type what they want in their own words.'),
            new Feature('search.ai', 'AI in plain-word search', 'AI helps with words our rules do not know. SRE pays, up to the daily limit.'),
            new Feature('search.alerts', 'Saved searches and alerts', 'Emails about new homes. Needs an email service.'),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        return $role->role !== Role::Admin && app(Features::class)->enabled('search.site', auth()->user()) ? [new MenuItem('Search', '/search', 'search', 11), new MenuItem('Saved', '/saved', 'saved', 12)] : [];
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class], 'listing.changed' => [OnListingChanged::class], 'people.profile-changed' => [OnProfileChanged::class], 'people.role-changed' => [OnProfileChanged::class]];
    }

    public function commands(): array
    {
        return [RebuildSearch::class, SendAlerts::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('search:alerts instant')->everyFiveMinutes()->withoutOverlapping(30)->onOneServer();
        $schedule->command('search:alerts daily')->timezone('Australia/Melbourne')->dailyAt('08:05')->withoutOverlapping(60)->onOneServer();
        $schedule->command('search:alerts weekly')->timezone('Australia/Melbourne')->weeklyOn(4, '08:20')->withoutOverlapping(60)->onOneServer();
        $schedule->command('search:rebuild --early')->everyTenMinutes()->withoutOverlapping(30)->onOneServer();
        $schedule->command('search:rebuild')->timezone('Australia/Melbourne')->dailyAt('03:30')->withoutOverlapping(300)->onOneServer();
    }

    public function bindings(): array
    {
        return [HomeFolders::class => FolderOfHome::class, HomeMatcher::class => Matcher::class, SearchEngine::class => PostgresEngine::class, HomeLists::class => Lists::class, SharedFolders::class => OpenFolders::class];
    }

    public function answers(): string
    {
        return SearchAnswers::class;
    }

    public function boot(): void
    {
        // A map asks again each time it moves.
        RateLimiter::for('map', fn (Request $request): Limit => Limit::perMinute(300)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }

    public function speed(): string
    {
        return SearchSpeed::class;
    }

    public function region(): string
    {
        return SearchRegion::class;
    }

    public function today(): string
    {
        return SearchToday::class;
    }

    public function samples(): string
    {
        return SearchSamples::class;
    }
}
