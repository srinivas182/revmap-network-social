<?php

declare(strict_types=1);

use App\Modules\Launch\LaunchController;
use App\Modules\Launch\PilotController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'staff:switches'])->prefix('admin/launch')->controller(LaunchController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::put('/steps/{key}', 'tick');
    Route::put('/day', 'day')->middleware('throttle:form');
    Route::get('/switches', 'waves');
    Route::post('/switches/{wave}', 'open')->middleware(['recent', 'throttle:form']);
    Route::get('/move', 'move');
    Route::post('/tell', 'tell')->middleware(['recent', 'throttle:form']);
    Route::get('/pilot', 'pilot');
    Route::post('/pilot', 'addAgency')->middleware('throttle:form');
    Route::delete('/pilot/{id}', 'endAgency')->whereNumber('id');
    Route::put('/pilot/days/{id}', 'answer')->whereNumber('id')->middleware('throttle:form');
});

Route::middleware(['auth', 'module:launch.pilot'])->prefix('pilot')->controller(PilotController::class)->group(function (): void {
    Route::get('/', 'show');
    Route::post('/', 'store')->middleware('throttle:form');
    Route::post('/agree', 'agree')->middleware('throttle:form');
});
