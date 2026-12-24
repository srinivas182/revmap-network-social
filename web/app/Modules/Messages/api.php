<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Modules\Messages\Api\AlertsShape;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:access.app', 'auth'])->group(function (): void {
    Route::prefix('alerts')->controller(AlertsController::class)->group(function (): void {
        Route::get('/', 'index')->middleware('shape:'.AlertsShape::class);
        Route::get('/count', 'count');
        Route::post('/read', 'read');
        // Marks it as read, and says which page it is about.
        Route::post('/{id}', 'open')->whereNumber('id');
    });
    Route::controller(PushController::class)->prefix('push')->group(function (): void {
        Route::put('/', 'store');
        Route::delete('/', 'destroy');
        Route::put('/choices', 'choose');
    });
});
