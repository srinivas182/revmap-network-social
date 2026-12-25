<?php

declare(strict_types=1);

namespace App\Modules\Access;

use Illuminate\Support\Facades\Route;

Route::controller(AppController::class)->group(function (): void {
    Route::get('/start', 'start');

    // A pilot member must be able to sign in before we know who they are.
    Route::middleware([AppIsOpen::class, Attempt::class, 'throttle:form'])->prefix('sign-in')->group(function (): void {
        Route::get('/now', 'now');
        Route::post('/', 'email');
        Route::post('/way', 'way');
        Route::post('/answer', 'answer');
    });

    Route::middleware('auth')->group(function (): void {
        Route::get('/me', 'me');
        Route::post('/sign-out', 'signOut');
        Route::post('/account/close', [CloseController::class, 'close'])->middleware('throttle:form');
    });
});
