<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use Illuminate\Support\Facades\Route;

Route::middleware(['module:rewards.on', 'throttle:form'])->where(['token' => '[A-Za-z0-9]{40}'])->controller(GiftController::class)->group(function (): void {
    Route::get('/gift/{token}', 'show');
    Route::post('/gift/{token}', 'choose');
});

Route::get('/rewards', MyRewardsController::class)->middleware(['auth', 'module:rewards.on']);

Route::middleware(['auth', 'module:rewards.on'])->prefix('engagement')->controller(EngagementController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/{id}', 'show')->whereNumber('id');
    Route::get('/{id}/file', 'file')->whereNumber('id');
});

Route::post('/rewards/{id}/again', [MyRewardsController::class, 'again'])->whereNumber('id')->middleware(['auth', 'module:rewards.on', 'throttle:form']);

Route::middleware(['auth', 'staff:money'])->prefix('admin/rewards')->group(function (): void {
    Route::controller(RulesController::class)->prefix('rules')->group(function (): void {
        Route::get('/', 'index');
        Route::get('/new', 'create');
        Route::post('/example', 'example');
        Route::post('/', 'store')->middleware('recent');
        Route::post('/starters', 'starters')->middleware('recent');
        Route::get('/{id}', 'show')->whereNumber('id');
        Route::put('/{id}', 'update')->whereNumber('id')->middleware('recent');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->middleware('recent');
        Route::post('/{id}/live', 'live')->whereNumber('id')->middleware('recent');
        Route::post('/{id}/stop', 'stop')->whereNumber('id')->middleware('recent');
    });
    Route::controller(RewardsController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{id}', 'show')->whereNumber('id');
        Route::post('/{id}', 'decide')->whereNumber('id')->middleware('recent');
        Route::post('/{id}/seller', 'askSeller')->whereNumber('id')->middleware('recent');
        Route::post('/{id}/phone', 'byPhone')->whereNumber('id')->middleware('recent');
        Route::post('/{id}/give', 'give')->whereNumber('id')->middleware('recent');
        Route::post('/{id}/again', 'again')->whereNumber('id')->middleware('recent');
        Route::post('/{id}/buyer', 'buyer')->whereNumber('id')->middleware('recent');
    });
});
