<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use Illuminate\Support\Facades\Route;

Route::controller(EarlyController::class)->prefix('early')->group(function (): void {
    Route::get('/', 'index');

    Route::middleware('auth')->group(function (): void {
        Route::post('/', 'buy')->middleware('throttle:form');
        Route::get('/homes', 'now');
        Route::put('/wants', 'wants')->middleware('throttle:form');
        Route::get('/in/{token}', 'enter')->where('token', '[A-Za-z0-9]{40}')->middleware(['module:early.on', 'throttle:form']);

        Route::prefix('home/{id}')->whereNumber(['id', 'guest'])->group(function (): void {
            Route::get('/', 'home')->middleware('throttle:places');
            Route::put('/', 'plan')->middleware('throttle:form');
            Route::put('/soon', 'tease')->middleware('throttle:form');
            Route::post('/friends', 'friend')->middleware('throttle:form');
            Route::post('/guests', 'invite')->middleware(['approved', 'throttle:form']);
            Route::delete('/guests/{guest}', 'drop');
        });
    });
});

Route::middleware(['auth', 'module:boosts.on'])->prefix('boosts')->controller(BoostsController::class)->group(function (): void {
    Route::get('/{id}', 'show')->whereNumber('id');

    Route::middleware(['role:agent,agency,staff,seller', 'can-do:listings'])->group(function (): void {
        Route::get('/', 'index');
        Route::post('/', 'buy')->middleware(['approved', 'throttle:form']);
    });
});

Route::get('/admin/boosts', AdminController::class)->middleware(['auth', 'staff:listings']);
