<?php

declare(strict_types=1);

use App\Modules\Control\ActivityController;
use App\Modules\Control\ModulesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'staff:switches'])->prefix('admin')->group(function (): void {
    Route::get('/modules', [ModulesController::class, 'index'])->name('modules.index');
    Route::put('/switches/{key}', [ModulesController::class, 'updateSwitch'])->name('switches.update');
    Route::put('/settings/{key}', [ModulesController::class, 'updateSetting'])->name('settings.update');
});

Route::get('/admin/activity', ActivityController::class)->middleware(['auth', 'staff:activity'])->name('activity.index');
