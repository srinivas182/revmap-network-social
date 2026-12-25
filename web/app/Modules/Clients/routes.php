<?php

declare(strict_types=1);

namespace App\Modules\Clients;

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:buyers-agent', 'approved'])->prefix('clients')->controller(AgentController::class)->whereNumber(['id', 'pick'])->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store')->middleware('throttle:form');
    Route::get('/{id}', 'show');
    Route::put('/{id}', 'wishFor');
    Route::post('/{id}/homes', 'pick')->middleware('throttle:places');
    Route::put('/{id}/homes/{pick}', 'note');
    Route::delete('/{id}/homes/{pick}', 'drop');
    Route::post('/{id}/paper', 'paper')->middleware('throttle:form');
    Route::get('/{id}/paper', 'open');
    Route::post('/{id}/end', 'end');
    Route::post('/{id}/again', 'again')->middleware('throttle:form');
});

Route::middleware('auth')->prefix('my-search')->controller(ClientController::class)->whereNumber(['id', 'pick'])->group(function (): void {
    Route::get('/', 'index');
    Route::get('/in/{token}', 'enter')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:form');
    Route::get('/{id}', 'show');
    Route::post('/{id}/homes/{pick}', 'answer')->middleware('throttle:places');
    Route::get('/{id}/paper', 'paper');
    Route::post('/{id}/agree', 'agree')->middleware('throttle:form');
    Route::post('/{id}/leave', 'leave');
});
