<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Modules\Sharing\Api\EarnShape;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:access.app', 'auth'])->group(function (): void {
    // The member's own link, so a home shared from the app counts too.
    Route::post('/shares', [ShareController::class, 'store'])->middleware('throttle:places');

    Route::middleware('module:sharing.earn')->controller(EarnController::class)->group(function (): void {
        Route::get('/share', 'index')->middleware('shape:'.EarnShape::class);
        Route::post('/share/{id}', 'kit')->whereNumber('id')->middleware('throttle:places');
        Route::post('/share/{id}/reel', 'reel')->whereNumber('id')->middleware('throttle:places');
        Route::post('/share/{id}/write', 'write')->whereNumber('id')->middleware('throttle:form');
    });
});
