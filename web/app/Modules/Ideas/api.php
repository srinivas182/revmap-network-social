<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Modules\Ideas\Api\IdeasShape;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:access.app', 'auth'])->prefix('ideas')->controller(IdeasController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('shape:'.IdeasShape::class);
    Route::post('/', 'store')->middleware('throttle:form');
    Route::get('/thanks', 'fresh');
    Route::get('/friends', 'friends')->middleware('throttle:places');
    Route::post('/give', 'give')->middleware('throttle:form');
    Route::post('/thanks/{id}/wall', 'wall')->whereNumber('id');
    Route::post('/thanks/{id}/seen', 'seen')->whereNumber('id');
});
