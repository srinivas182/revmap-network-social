<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Modules\People\Api\RolesShape;
use App\Modules\People\Api\TodayShape;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'module:access.app'])->group(function (): void {
    Route::get('/today', HomeController::class)->middleware('shape:'.TodayShape::class);
    Route::post('/role', [RolesController::class, 'switch']);
    Route::post('/role/for', [RolesController::class, 'openFor']);
    Route::get('/roles', [RolesController::class, 'index'])->middleware('shape:'.RolesShape::class);
    Route::post('/roles', [RolesController::class, 'store'])->middleware('throttle:form');
});
