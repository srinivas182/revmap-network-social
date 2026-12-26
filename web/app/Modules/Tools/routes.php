<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use Illuminate\Support\Facades\Route;

Route::prefix('calculators')->controller(CalculatorsController::class)->group(function (): void {
    Route::get('/', 'show');
    Route::get('/duty', 'duty')->middleware('throttle:places');
    Route::get('/homes', 'homes')->middleware('throttle:places');
    Route::get('/fees', 'fees')->middleware('throttle:places');
});

Route::middleware(['auth', 'module:tools.checks'])->controller(ChecksController::class)->group(function (): void {
    Route::get('/compare', 'compare');
    Route::get('/home-check/{id}', 'show')->whereNumber('id');
    Route::put('/home-check/{id}', 'save')->whereNumber('id')->middleware('throttle:places');
    Route::post('/home-check/{id}/photos', 'addPhoto')->whereNumber('id')->middleware('throttle:places');
    Route::post('/home-check/{id}/tell', 'tell')->whereNumber('id')->middleware('throttle:form');
    Route::get('/home-check/photos/{key}', 'photo')->whereUuid('key');
    Route::delete('/home-check/photos/{key}', 'dropPhoto')->whereUuid('key')->middleware('throttle:form');
});

Route::middleware(['auth', 'staff:pages'])->prefix('admin/duty')->controller(AdminDutyController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::put('/{id}', 'update')->whereNumber('id');
});
