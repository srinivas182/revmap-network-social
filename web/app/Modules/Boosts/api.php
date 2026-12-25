<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Modules\Boosts\Api\EarlyShape;
use Illuminate\Support\Facades\Route;

// Paying and boosting are on the website. In the app members see the homes and choose what they want to hear about.
Route::middleware(['module:access.app', 'auth', 'module:early.on'])->prefix('early')->controller(EarlyController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('shape:'.EarlyShape::class);
    Route::put('/wants', 'wants')->middleware('throttle:form');
});
