<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Modules\Payouts\Api\DetailsShape;
use App\Modules\Payouts\Api\PayoutShape;
use Illuminate\Support\Facades\Route;

// The app has no "prove who you are" page. A new bank account waits some days, and the member gets an email at once.
Route::middleware(['module:access.app', 'auth'])->prefix('payout')->group(function (): void {
    Route::get('/', [PayoutController::class, 'index'])->middleware('shape:'.PayoutShape::class);
    Route::get('/sum', [PayoutController::class, 'sum'])->middleware('throttle:places');
    Route::get('/details', [DetailsController::class, 'show'])->middleware('shape:'.DetailsShape::class);

    Route::middleware('throttle:form')->group(function (): void {
        Route::post('/', [PayoutController::class, 'ask']);
        Route::post('/{id}/cancel', [PayoutController::class, 'cancel'])->whereNumber('id');
        Route::post('/details/check', [DetailsController::class, 'check']);
        Route::post('/details', [DetailsController::class, 'save']);
    });
});
