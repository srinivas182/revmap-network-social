<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use Illuminate\Support\Facades\Route;

Route::controller(PublicGroupController::class)->group(function (): void {
    Route::get('/groups', 'index');
    Route::get('/groups/places', 'places')->middleware('throttle:map');
    Route::get('/groups/{slug}', 'show')->where('slug', '[a-z0-9-]{1,160}');
    Route::post('/groups/{id}/support', 'support')->whereNumber('id')->middleware(['auth', 'throttle:form']);
});

Route::middleware('auth')->prefix('group')->controller(GroupController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/join/{token}', 'invitation')->where('token', '[A-Za-z0-9]{40}');
    Route::post('/join/{token}', 'join')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:form');

    Route::prefix('{id}')->whereNumber('id')->group(function (): void {
        Route::get('/sum', 'sum')->middleware('throttle:places');
        Route::get('/papers/{paper}', 'paper')->whereNumber('paper')->middleware('throttle:form');
        Route::get('/bank', 'bank')->middleware('recent');

        Route::middleware('throttle:form')->group(function (): void {
            Route::post('/page', 'page');
            Route::post('/words', 'words');
            Route::middleware('recent')->group(function (): void {
                Route::post('/invite', 'invite');
                Route::delete('/people/{person}', 'drop')->whereNumber('person');
                Route::post('/bank', 'saveBank');
                Route::post('/pay', 'pay');
                Route::post('/asks/{ask}', 'decide')->whereNumber('ask');
            });
        });
    });
});

// The seller of a home picks who it helps.
Route::middleware('auth')->prefix('sell/homes/{id}/gift')->whereNumber('id')->controller(GiftController::class)->group(function (): void {
    Route::get('/', 'show')->middleware('throttle:places');
    Route::post('/', 'update')->middleware('throttle:form');
});

Route::middleware(['auth', 'staff:people'])->prefix('admin/groups')->controller(AdminGroupsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/{id}', 'show')->whereNumber('id');
    Route::get('/gifts', 'gifts')->middleware('recent');
    Route::post('/', 'store')->middleware('recent');
    Route::post('/{id}', 'decide')->whereNumber('id');
    Route::post('/{id}/stop', 'stop')->whereNumber('id')->middleware('recent');
});
