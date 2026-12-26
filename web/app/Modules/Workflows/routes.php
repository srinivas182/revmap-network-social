<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('workflows')->controller(WorkflowsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/new', 'create');
    Route::post('/', 'store')->middleware('throttle:places');
    Route::post('/draft', 'draft')->middleware('throttle:form');
    Route::post('/try', 'try')->middleware('throttle:places');
    Route::get('/{id}', 'edit')->whereNumber('id');
    Route::put('/{id}', 'update')->whereNumber('id');
    Route::put('/{id}/switch', 'switch')->whereNumber('id');
    Route::delete('/{id}', 'drop')->whereNumber('id');
});
