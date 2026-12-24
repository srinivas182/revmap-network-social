<?php

declare(strict_types=1);

use App\Modules\Health\HealthController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'staff'])->prefix('admin/health')->controller(HealthController::class)->group(function (): void {
    Route::get('/', 'index')->name('health.index');
    Route::post('/', 'check')->middleware('throttle:6,1')->name('health.check');
});
