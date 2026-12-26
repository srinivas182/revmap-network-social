<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('tasks')->controller(TasksController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/people', 'people')->middleware('throttle:places');
    Route::post('/', 'store')->middleware('throttle:places');
    Route::post('/quick', 'quick')->middleware('throttle:places');
    Route::post('/steps', 'steps')->middleware('throttle:form');
    Route::get('/{id}', 'show')->whereNumber('id');
    Route::put('/{id}', 'update')->whereNumber('id');
    Route::put('/{id}/done', 'done')->whereNumber('id');
    Route::post('/{id}/step', 'step')->whereNumber('id')->middleware('throttle:chat');
    Route::put('/{id}/move', 'move')->whereNumber('id');
    Route::post('/{id}/notes', 'note')->whereNumber('id')->middleware('throttle:places');
    Route::delete('/{id}', 'drop')->whereNumber('id');
});
