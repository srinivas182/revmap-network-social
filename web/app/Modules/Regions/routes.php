<?php

declare(strict_types=1);

use App\Modules\Regions\RegionsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'staff:people'])->prefix('admin/regions')->controller(RegionsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store')->middleware('throttle:form');
    Route::get('/{id}', 'show')->whereNumber('id');
    Route::put('/{id}', 'update')->whereNumber('id')->middleware('throttle:form');
    Route::put('/{id}/steps/{key}', 'tick')->whereNumber('id');
    Route::post('/{id}/open', 'open')->whereNumber('id')->middleware('throttle:form');
});
