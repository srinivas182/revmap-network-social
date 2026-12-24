<?php

declare(strict_types=1);

namespace App\Modules\Places;

use Illuminate\Support\Facades\Route;

Route::get('/places/suburbs', [PlacesController::class, 'suburbs'])->middleware('throttle:places');
Route::get('/places/addresses', [PlacesController::class, 'addresses'])->middleware(['auth', 'throttle:places']);
