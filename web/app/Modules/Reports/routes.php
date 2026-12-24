<?php

declare(strict_types=1);

use App\Modules\Reports\ResultsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'module:reports.on', 'role:agency,agent,staff,property-manager', 'can-do:reports', 'approved'])->prefix('results')->controller(ResultsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/records', 'records');
    Route::post('/notes', 'notes')->middleware('throttle:form');
});
