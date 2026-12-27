<?php

declare(strict_types=1);

use App\Modules\Regions\RegionsController;
use App\Modules\Regions\WaitingController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:regions.waiting')->prefix('waiting')->controller(WaitingController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('throttle:places');
    Route::post('/', 'store')->middleware('throttle:form');
    Route::get('/stop/{token}', 'ask')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:form');
    Route::post('/stop/{token}', 'stop')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:form');
});

Route::middleware(['auth', 'staff:people'])->prefix('admin/regions')->controller(RegionsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store')->middleware('throttle:form');
    Route::get('/{id}', 'show')->whereNumber('id');
    Route::put('/{id}', 'update')->whereNumber('id')->middleware('throttle:form');
    Route::put('/{id}/steps/{key}', 'tick')->whereNumber('id');
    Route::post('/{id}/open', 'open')->whereNumber('id')->middleware('throttle:form');
});
