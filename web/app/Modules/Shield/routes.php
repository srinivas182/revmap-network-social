<?php

declare(strict_types=1);

use App\Modules\Shield\ShieldController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'staff:security'])->prefix('admin/security')->controller(ShieldController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/alerts/{id}', 'alert')->whereNumber('id');
    Route::post('/practice', 'practice')->middleware('throttle:form');
    Route::get('/plan', 'plan');
    Route::post('/plan', 'start');
    Route::post('/plan/{id}/step', 'step')->whereNumber('id');
    Route::middleware('recent')->group(function (): void {
        Route::post('/addresses', 'close');
        Route::delete('/addresses', 'open');
        Route::post('/plan/{id}/close', 'finish')->whereNumber('id');
    });
});
