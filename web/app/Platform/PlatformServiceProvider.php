<?php

declare(strict_types=1);

namespace App\Platform;

use App\Platform\Console\MakeModule;
use App\Platform\Features\Features;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Roles\CurrentRole;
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
    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class, fn (): ModuleRegistry => new ModuleRegistry(app_path('Modules')));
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

        $this->commands([MakeModule::class]);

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
        }
    }
}
