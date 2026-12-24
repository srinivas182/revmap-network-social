<?php

declare(strict_types=1);

namespace App\Modules\Places;

use Illuminate\Support\Facades\Route;

Route::get('/places', [PlacesController::class, 'suburbs'])->middleware('throttle:places');
