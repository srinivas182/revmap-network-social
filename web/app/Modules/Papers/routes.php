<?php

declare(strict_types=1);

use App\Modules\Papers\PapersController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:module.papers')->controller(PapersController::class)->group(function (): void {
    Route::get('/papers/home/{home}', 'show')->whereNumber('home')->middleware('throttle:form');
    Route::get('/papers/{id}/file', 'file')->whereNumber('id')->middleware('throttle:form');

    Route::get('/papers/get/{home}', 'get')->whereNumber('home')->middleware('throttle:form');
    Route::post('/papers/join/{home}', 'join')->whereNumber('home')->middleware('throttle:form');
    Route::post('/papers/home/{home}', 'ask')->whereNumber('home')->middleware(['auth', 'throttle:form']);

    Route::middleware(['auth', 'role:agent,agency,staff,property-manager,seller', 'can-do:listings'])->group(function (): void {
        Route::get('/listings/{home}/papers', 'index')->whereNumber('home');
        Route::post('/listings/{home}/papers', 'store')->whereNumber('home')->middleware('throttle:form');
        Route::put('/papers/{id}', 'change')->whereNumber('id');
        Route::delete('/papers/{id}', 'drop')->whereNumber('id');
    });
});
