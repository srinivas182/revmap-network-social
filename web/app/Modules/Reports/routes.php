<?php

declare(strict_types=1);

use App\Modules\Reports\AdminReportsController;
use App\Modules\Reports\MadeController;
use App\Modules\Reports\ResultsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'module:reports.on', 'role:agency,agent,staff,property-manager', 'can-do:reports', 'approved'])->prefix('results')->controller(ResultsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/records', 'records');
    Route::post('/notes', 'notes')->middleware('throttle:form');
});

Route::middleware('module:reports.make')->controller(MadeController::class)->group(function (): void {
    Route::get('/report/{token}', 'open')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:places');
    Route::get('/report/{token}/pdf', 'openPdf')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:form');

    Route::middleware(['auth', 'role:agency,agent,staff,property-manager', 'can-do:reports', 'approved'])->prefix('reports')->whereNumber('id')->group(function (): void {
        Route::get('/', 'index');
        Route::post('/price', 'price')->middleware('throttle:form');
        Route::post('/home', 'home')->middleware('throttle:form');
        Route::post('/team', 'team')->middleware('throttle:form');
        Route::get('/{id}', 'show');
        Route::get('/{id}/pdf', 'pdf')->middleware('throttle:form');
        Route::post('/{id}/share', 'share')->middleware('throttle:form');
        Route::delete('/{id}', 'drop');
    });
});

Route::middleware('auth')->prefix('admin/reports')->controller(AdminReportsController::class)->group(function (): void {
    Route::middleware('staff:money')->group(function (): void {
        Route::get('/', 'index');
        Route::post('/again', 'again')->middleware('throttle:form');
        Route::get('/table', 'table');
        Route::get('/pdf', 'pdf');
    });
});
