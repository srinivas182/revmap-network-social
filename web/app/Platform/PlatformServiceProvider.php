<?php

declare(strict_types=1);

namespace App\Platform;

use App\Platform\Console\MakeModule;
use App\Platform\Features\Features;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class, fn (): ModuleRegistry => new ModuleRegistry(app_path('Modules')));
        $this->app->scoped(Features::class);
        $this->app->scoped(Settings::class);
    }

    public function boot(ModuleRegistry $modules): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        Date::use(CarbonImmutable::class);
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Read from config, so it still works when config is cached.
        TrustProxies::at(config('app.trusted_proxies'));

        $this->commands([MakeModule::class]);

        foreach ($modules->all() as $module) {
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
