<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use Illuminate\Support\Facades\Route;

Route::get('/reference/{token}', [ReferenceController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:places');
Route::post('/reference/{token}', [ReferenceController::class, 'answer'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:form');

Route::middleware('auth')->controller(RenterController::class)->whereNumber('id')->group(function (): void {
    Route::get('/apply/{id}', 'apply');
    Route::post('/apply/{id}', 'send')->middleware('throttle:form');

    Route::prefix('renting')->group(function (): void {
        Route::get('/', 'index');
        Route::put('/form', 'save')->middleware('throttle:form');
        Route::delete('/form', 'forget');
        Route::post('/papers', 'add')->middleware('throttle:form');
        Route::get('/papers/{id}', 'open');
        Route::delete('/papers/{id}', 'drop');
        Route::post('/{id}/answer', 'answer')->middleware('throttle:form');
    });
});

Route::middleware(['auth', 'role:agent,agency,staff,property-manager', 'can-do:listings', 'approved'])->prefix('applications')->controller(ManagerController::class)->whereNumber(['id', 'at'])->group(function (): void {
    Route::get('/', 'index');
    Route::get('/{id}', 'show');
    Route::post('/{id}', 'move')->middleware('throttle:form');
    Route::post('/{id}/references', 'references')->middleware('throttle:form');
    Route::get('/{id}/papers/{at}', 'paper')->middleware('throttle:places');
});
