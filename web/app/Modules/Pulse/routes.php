<?php

declare(strict_types=1);

use App\Modules\Pulse\PulseController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:module.pulse')->prefix('pulse')->controller(PulseController::class)->group(function (): void {
    // The page of a home tells what a visitor did. Nothing comes back.
    Route::post('/{home}', 'beat')->whereNumber('home')->middleware('throttle:120,1');

    Route::middleware(['auth', 'role:any'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{home}', 'show')->whereNumber('home');
        Route::get('/{home}/file/{kind}', 'file')->whereNumber('home')->whereIn('kind', ['csv', 'xlsx', 'pdf'])->middleware('throttle:form');
    });
});
