<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use Illuminate\Support\Facades\Route;

Route::get('/s/{token}', [ShareController::class, 'follow'])->where('token', '[A-Za-z0-9]{10}');

Route::middleware('auth')->group(function (): void {
    Route::post('/shares', [ShareController::class, 'store'])->middleware('throttle:form');
    Route::get('/shares', [ShareController::class, 'index']);
});
