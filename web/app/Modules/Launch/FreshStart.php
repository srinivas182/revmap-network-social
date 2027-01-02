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
        'users', 'migrations', 'feature_switches', 'settings', 'integrations', 'store_goodbyes', 'products', 'product_prices', 'coupons', 'site_pages', 'help_articles', 'letter_editions', 'letter_sends', 'workflows', 'reward_rules', 'ask_types', 'bonus_levels', 'referral_levels', 'subscription_plans', 'subscription_levels', 'seller_states', 'stay_terms', 'offer_states', 'regions',
        'place_suburbs', 'place_addresses', 'place_files', 'place_schools', 'place_school_zones', 'place_school_shapes', 'market_files', 'market_sales', 'market_middles', 'market_tests', 'duty_rates', 'launch_ticks', 'banners', 'old_links', 'audit_log', 'backups', 'breach_cases', 'scale_trials',
        // The way in of the SRE team.
        'passkeys', 'authenticators', 'backup_codes',
    ];

    private const FOLDERS = ['listings', 'people', 'adverts', 'groups', 'proofs', 'renters', 'authorities', 'checks', 'documents', 'folders', 'mails', 'home-checks', 'home-records', 'stays', 'stay-proofs', 'papers', 'offers', 'talks', 'ideas', 'packs', 'listing-uploads', 'feeds'];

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
            // The activity log can never be changed, so who stands in it stays as a number without a person.
            $known = DB::table('audit_log')->whereNotNull('user_id')->distinct()->pluck('user_id')->all();
            User::query()->where('is_staff', false)->whereNotIn('id', $known)->delete();
            User::query()->where('is_staff', false)->each(fn (User $user): bool => $user->forceFill(['name' => 'Someone who left', 'email' => "closed-{$user->id}@closed.invalid", 'phone' => null, 'phone_verified_at' => null, 'email_verified_at' => null, 'password' => null, 'remember_token' => null, 'share_code' => null, 'last_role' => null, 'introduced_by' => null, 'closes_at' => null, 'suspended_at' => now()])->save());
            DB::table('place_addresses')->where('pid', 'like', 'SAMPLE%')->delete();
            $audit->record('platform.fresh-start', 'platform', after: ['people' => $people]);
        });

        foreach (self::FOLDERS as $folder) {
            Storage::disk('public')->deleteDirectory($folder);
            Storage::disk('local')->deleteDirectory($folder);
            Storage::disk('media')->deleteDirectory($folder);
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
