<?php

declare(strict_types=1);

namespace App\Modules\Market;

use Illuminate\Support\Facades\Route;

Route::middleware('module:market.range')->prefix('price-range')->controller(RangeController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/how', 'how');
    Route::post('/', 'ask')->middleware('throttle:form');

    Route::middleware('auth')->whereNumber('id')->group(function (): void {
        Route::post('/homes', 'save')->middleware('throttle:form');
        Route::put('/homes/{id}', 'save')->middleware('throttle:form');
        Route::delete('/homes/{id}', 'drop');
        Route::post('/sales/{id}/doubt', 'doubt')->middleware('throttle:form');
    });
});

Route::middleware(['auth', 'staff:listings'])->prefix('admin/market')->controller(AdminController::class)->whereNumber('id')->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::post('/test', 'test');
    Route::delete('/{id}', 'drop');
    Route::post('/doubts/{id}', 'decide');
});
