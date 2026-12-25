<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Modules\Groups\Api\GroupShape;
use Illuminate\Support\Facades\Route;

// The bank account and the page are changed on the website. In the app a manager sees the numbers, asks for money and agrees.
Route::middleware(['module:access.app', 'auth'])->prefix('group')->controller(GroupController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('shape:'.GroupShape::class);

    Route::prefix('{id}')->whereNumber('id')->group(function (): void {
        Route::get('/sum', 'sum')->middleware('throttle:places');
        Route::post('/pay', 'pay')->middleware('throttle:form');
        Route::post('/asks/{ask}', 'decide')->whereNumber('ask')->middleware('throttle:form');
    });
});

// The seller of a home picks who it helps.
Route::middleware(['module:access.app', 'auth'])->prefix('sell/homes/{id}/gift')->whereNumber('id')->controller(GiftController::class)->group(function (): void {
    Route::get('/', 'show')->middleware('throttle:places');
    Route::post('/', 'update')->middleware('throttle:form');
});
