<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Modules\Offers\Api\ListShape;
use App\Modules\Offers\Api\RoundShape;
use Illuminate\Support\Facades\Route;

// Setting up a round, ID papers of others and the record are on the website.
Route::middleware(['module:access.app', 'auth', 'module:module.offers'])->prefix('offers')->controller(OffersController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('shape:'.ListShape::class);
    Route::prefix('{id}')->whereNumber(['id', 'offer', 'at'])->group(function (): void {
        Route::get('/', 'show')->middleware('shape:'.RoundShape::class);
        // A buyer.
        Route::post('/offer', 'offer')->middleware('throttle:form');
        Route::post('/raise', 'raise')->middleware('throttle:form');
        Route::post('/back', 'back')->middleware('throttle:form');
        // The agent or the seller.
        Route::middleware(['role:agent,agency,staff,seller', 'can-do:offers', 'approved', 'agency-may:offers.by-agency', 'throttle:form'])->group(function (): void {
            Route::post('/propose/{offer}', 'propose');
            Route::post('/progress/{offer}', 'progress');
            Route::post('/code/{offer}', 'code');
            Route::post('/choose/{offer}', 'choose');
            Route::post('/fell', 'fell');
            Route::post('/finish', 'finish');
            Route::post('/stop', 'stop');
            Route::post('/later', 'later');
        });
    });
});
