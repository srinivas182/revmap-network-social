<?php

declare(strict_types=1);

namespace App\Modules\Places;

use Illuminate\Support\Facades\Route;

Route::get('/places/suburbs', [PlacesController::class, 'suburbs'])->middleware('throttle:places');
Route::get('/places/addresses', [PlacesController::class, 'addresses'])->middleware(['auth', 'throttle:places']);

Route::middleware(['auth', 'staff:integrations'])->prefix('admin/schools')->controller(AdminSchoolsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::post('/zones', 'zones')->middleware('throttle:form');
});
