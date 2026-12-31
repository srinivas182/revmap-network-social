<?php

declare(strict_types=1);

namespace App\Platform;

use App\Platform\Console\MakeModule;
use App\Platform\Events\TryAgain;
use App\Platform\Features\Features;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Roles\CurrentRole;
use App\Platform\Samples\MakeSamples;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class PlatformServiceProvider extends ServiceProvider
{
    /** Doors for machines: CRMs, Stripe, the post and our FTP server. */
    private const MACHINES = ['feeds/*', 'feeds-door', 'soldly/news', 'stripe/news', 'hooks/*'];

    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class, fn (): ModuleRegistry => new ModuleRegistry(app_path('Modules')));
        // The address of the passkey package has no rule of its own. Here, because the package adds it before we start.
        Route::pattern('passkey', '[0-9]{1,18}');
        $this->app->scoped(Features::class);
        $this->app->scoped(Settings::class);
        $this->app->scoped(CurrentRole::class);
    }

    public function boot(ModuleRegistry $modules): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        Date::use(CarbonImmutable::class);
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Read from config, so it still works when config is cached.
        TrustProxies::at(config('app.trusted_proxies'));

        // Counted for each page and person. A whole office shares one address, so
        // signed-out pages allow more; codes and passwords have their own limits.
        RateLimiter::for('form', fn (Request $request): Limit => $request->user() === null
            ? Limit::perMinute(90)->by($request->route()?->uri().'|'.$request->ip())
            : Limit::perMinute(30)->by($request->route()?->uri().'|'.$request->user()->getAuthIdentifier()));

        // Every page of the website, so nobody can copy the whole site or press one button a thousand times.
        // Machines that send news have their own limit.
        RateLimiter::for('site', function (Request $request): array {
            $who = (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());

            return [
                Limit::perMinute(600)->by("site|{$who}"),
                ...($request->isMethodSafe() || $request->is(self::MACHINES) ? [] : [Limit::perMinute(120)->by("press|{$who}")]),
            ];
        });
        RateLimiter::for('machines', fn (Request $request): Limit => Limit::perMinute(600)->by('machine|'.$request->path().'|'.$request->ip()));

        // One phone, or one address for people who have not signed in.
        RateLimiter::for('app', fn (Request $request): Limit => Limit::perMinute(400)->by('app|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        $this->commands([MakeModule::class, MakeSamples::class, TryAgain::class]);

        foreach ($modules->all() as $module) {
            $module->boot();
            $this->loadMigrationsFrom($module->path('Database/Migrations'));
            $this->commands($module->commands());

            foreach ($module->bindings() as $contract => $class) {
                $this->app->bind($contract, $class);
            }

            if (! $this->app->routesAreCached() && is_file($module->path('routes.php'))) {
                Route::middleware(['web', ...$module->isCore() ? [] : ['module:'.$module->switchKey()]])
                    ->group($module->path('routes.php'));
            }

            if (! $this->app->routesAreCached() && is_file($module->path('api.php'))) {
                Route::middleware(['app', ...$module->isCore() ? [] : ['module:'.$module->switchKey()]])->prefix('api/v1')
                    ->group($module->path('api.php'));
            }
        }
    }
}
