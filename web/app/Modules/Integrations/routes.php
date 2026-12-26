<?php

declare(strict_types=1);

use App\Modules\Integrations\IntegrationsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'staff:integrations'])->prefix('admin/integrations')->controller(IntegrationsController::class)->group(function (): void {
    Route::get('/', 'index')->name('integrations.index');
    Route::get('/{service}', 'show')->name('integrations.show');
    Route::put('/{service}', 'update')->name('integrations.update');
    Route::put('/{service}/settings', 'settings')->name('integrations.settings');
    Route::post('/{service}/test', 'test')->middleware('throttle:form')->name('integrations.test');
    Route::put('/{service}/switch', 'switch')->name('integrations.switch');
});
