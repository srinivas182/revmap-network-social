<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('payout')->group(function (): void {
    Route::get('/', [PayoutController::class, 'index']);
    Route::get('/sum', [PayoutController::class, 'sum'])->middleware('throttle:places');
    Route::get('/papers/{id}', [PayoutController::class, 'paper'])->whereNumber('id')->middleware('throttle:form');
    Route::get('/details', [DetailsController::class, 'show'])->middleware('recent:5');
    Route::get('/stripe/back', [StripeController::class, 'back']);
    Route::get('/stripe/again', [StripeController::class, 'back']);
    Route::post('/details/check', [DetailsController::class, 'check'])->middleware('throttle:form');
    Route::post('/details/bank', [DetailsController::class, 'bank'])->middleware('throttle:form');

    Route::middleware(['recent', 'throttle:form'])->group(function (): void {
        Route::post('/', [PayoutController::class, 'ask']);
        Route::post('/{id}/cancel', [PayoutController::class, 'cancel'])->whereNumber('id');
        Route::post('/details', [DetailsController::class, 'save']);
        Route::post('/way', [StripeController::class, 'way']);
        Route::post('/stripe', [StripeController::class, 'join']);
    });
});

Route::middleware(['auth', 'staff:money'])->prefix('admin/payouts')->controller(AdminPayoutsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/batches/{id}', 'show')->whereNumber('id');

    Route::middleware('recent')->group(function (): void {
        Route::post('/prepare', 'prepare');
        Route::post('/batches/{id}/agree', 'agree')->whereNumber('id');
        Route::post('/batches/{id}/back', 'back')->whereNumber('id');
        Route::post('/batches/{id}/again', 'again')->whereNumber('id');
        Route::post('/batches/{id}/stop', 'stop')->whereNumber('id');
        Route::get('/batches/{id}/file', 'file')->whereNumber('id');
        Route::post('/batches/{id}/paid', 'paid')->whereNumber('id');
        Route::post('/{id}/returned', 'returned')->whereNumber('id');
        Route::post('/{id}/now', 'now')->whereNumber('id');
        Route::post('/{id}/refuse', 'refuse')->whereNumber('id');
        Route::get('/people/{id}', 'person')->whereNumber('id');
        Route::post('/people/{id}', 'decide')->whereNumber('id');
        Route::get('/table/{year}', 'table')->where('year', '20\d\d');
        Route::get('/papers/{id}', 'paper')->whereNumber('id');
    });
});
