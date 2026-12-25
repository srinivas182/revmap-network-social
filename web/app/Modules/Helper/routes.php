<?php

declare(strict_types=1);

namespace App\Modules\Helper;

use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('helper')->controller(HelperController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/make', 'make')->middleware('throttle:form');
    Route::post('/hide', 'hide')->middleware('throttle:form');
    Route::post('/vote', 'vote')->middleware('throttle:form');
});
