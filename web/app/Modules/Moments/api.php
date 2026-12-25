<?php

declare(strict_types=1);

namespace App\Modules\Moments;

use App\Modules\Moments\Api\MomentsShape;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:access.app', 'auth', 'module:module.moments'])->prefix('moments')->controller(MomentsController::class)->whereNumber('id')->group(function (): void {
    Route::get('/', 'index')->middleware('shape:'.MomentsShape::class);
    Route::get('/fresh', 'fresh');
    Route::put('/choices', 'choose');
    Route::post('/{id}/seen', 'seen');
    Route::post('/{id}/address', 'address');
    Route::post('/{id}/kit', 'kit')->middleware('throttle:places');
    Route::post('/{id}/reel', 'reel')->middleware('throttle:places');
});
