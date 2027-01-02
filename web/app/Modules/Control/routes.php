<?php

declare(strict_types=1);

use App\Modules\Control\ActivityController;
use App\Modules\Control\ChangesController;
use App\Modules\Control\FindController;
use App\Modules\Control\ModulesController;
use App\Modules\Control\TrialController;
use App\Modules\Control\WorkController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'staff:switches'])->prefix('admin')->group(function (): void {
    Route::get('/modules', [ModulesController::class, 'index'])->name('modules.index');
    Route::get('/switch-people', [ModulesController::class, 'find'])->middleware('throttle:places');
    Route::put('/switches/{key}', [ModulesController::class, 'updateSwitch'])->name('switches.update');
    Route::put('/settings/{key}', [ModulesController::class, 'updateSetting'])->name('settings.update');
    Route::get('/changes-before', [ModulesController::class, 'history']);
    Route::post('/trial/{key}', [TrialController::class, 'start']);
    Route::delete('/trial', [TrialController::class, 'stop']);
    Route::put('/trial', [TrialController::class, 'publish']);
});

Route::get('/admin/activity', ActivityController::class)->middleware(['auth', 'staff:activity'])->name('activity.index');

// Every person at SRE has this page. It shows only what they may decide.
Route::middleware(['auth', 'staff'])->prefix('admin')->group(function (): void {
    Route::get('/find', FindController::class)->middleware(['module:control.find', 'throttle:places']);
    Route::get('/work', [WorkController::class, 'index']);
    Route::put('/work/{key}', [WorkController::class, 'give'])->where('key', '[a-z0-9.-]{3,60}');
    Route::get('/changes/{id}', [ChangesController::class, 'show'])->whereNumber('id');
    Route::post('/changes/{id}', [ChangesController::class, 'decide'])->whereNumber('id')->middleware('recent');
});
