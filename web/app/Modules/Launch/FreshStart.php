<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Models\User;
use App\Platform\Audit\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Before opening day: takes away the people, their homes and everything that belongs to them. What the SRE team
 * set up stays: switches, settings, integrations, packages, prices, rules, pages, places, and the team itself.
 */
final class FreshStart extends Command
{
    /** What the SRE team set up, and what comes from public files. A test fails when a new table is on neither list. */
    public const KEEP = [
        'users', 'migrations', 'feature_switches', 'settings', 'integrations', 'products', 'product_prices', 'coupons', 'site_pages', 'help_articles', 'letter_editions', 'letter_sends', 'workflows', 'reward_rules', 'ask_types', 'bonus_levels', 'subscription_plans', 'subscription_levels', 'seller_states', 'offer_states', 'regions',
        'place_suburbs', 'place_addresses', 'place_files', 'place_schools', 'place_school_zones', 'place_school_shapes', 'market_files', 'market_sales', 'market_middles', 'market_tests', 'duty_rates', 'launch_ticks', 'old_links', 'audit_log', 'backups', 'breach_cases', 'scale_trials',
        // The way in of the SRE team.
        'passkeys', 'authenticators', 'backup_codes',
    ];

    private const FOLDERS = ['listings', 'people', 'adverts', 'groups', 'proofs', 'renters', 'authorities', 'checks', 'documents'];

    private const WORDS = 'CLEAR PEOPLE AND HOMES';

    protected $signature = 'platform:fresh-start';

    protected $description = 'Before opening day: remove all people and homes, and keep every setting';

    public function handle(Audit $audit): int
    {
        $people = User::query()->where('is_staff', false)->count();
        $team = User::query()->where('is_staff', true)->count();
        $this->warn("This removes {$people} people, ".DB::table('listings')->count().' homes, and all their leads, visits, messages, adverts, bills and rewards.');
        $this->line("It keeps every switch, setting, key, package, price, rule and page, and the {$team} accounts of the SRE team.");

        if ($team === 0) {
            $this->error('Make an account for the SRE team first: php artisan platform:staff');

            return self::FAILURE;
        }

        if ($this->ask('Type '.self::WORDS.' to go on') !== self::WORDS) {
            $this->info('Nothing was changed.');

            return self::FAILURE;
        }

        if (Artisan::call('platform:backup') !== self::SUCCESS) {
            $this->error('The backup did not work, so nothing was changed.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($audit, $people): void {
            $clear = array_values(array_diff(self::tables(), self::KEEP));
            // The roles of the team itself, without an agency, come back.
            $roles = DB::table('memberships')->whereNull('agency_id')->whereIn('user_id', User::query()->where('is_staff', true)->select('id'))->get()->map(fn (object $row): array => (array) $row)->all();
            DB::statement('set constraints all immediate');
            DB::statement('truncate table '.implode(', ', array_map(fn (string $table): string => '"'.$table.'"', $clear)));
            User::query()->where('is_staff', true)->update(['introduced_by' => null, 'last_role' => null]);
            $roles === [] || DB::table('memberships')->insert($roles);
            User::query()->where('is_staff', false)->delete();
            DB::table('place_addresses')->where('pid', 'like', 'SAMPLE%')->delete();
            $audit->record('platform.fresh-start', 'platform', after: ['people' => $people]);
        });

        foreach (self::FOLDERS as $folder) {
            Storage::disk('public')->deleteDirectory($folder);
            Storage::disk('local')->deleteDirectory($folder);
        }

        Cache::flush();
        $this->info('Done. The site is empty and ready, with everything as you set it. Everyone signs in again.');

        return self::SUCCESS;
    }

    /** @return list<string> */
    public static function tables(): array
    {
        return array_values(array_map(fn (array $table): string => $table['name'], array_filter(Schema::getTables(), fn (array $table): bool => $table['schema'] === 'public')));
    }
}
