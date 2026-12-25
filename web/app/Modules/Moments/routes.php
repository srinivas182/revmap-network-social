<?php

declare(strict_types=1);

namespace App\Modules\Moments;

use Illuminate\Support\Facades\Route;

Route::get('/moments/picture/{id}', [MomentsController::class, 'picture'])->whereNumber('id')->middleware(['signed', 'throttle:places'])->name('moment.picture');

Route::middleware(['auth', 'module:module.moments'])->prefix('moments')->controller(MomentsController::class)->whereNumber('id')->group(function (): void {
    Route::get('/', 'index');
    Route::put('/choices', 'choose');
    Route::post('/{id}/seen', 'seen');
    Route::post('/{id}/address', 'address');
    Route::post('/{id}/kit', 'kit')->middleware('throttle:places');
    Route::post('/{id}/reel', 'reel')->middleware('throttle:places');
});
