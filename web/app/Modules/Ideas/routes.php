<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('ideas')->controller(IdeasController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store')->middleware('throttle:form');
    Route::get('/friends', 'friends')->middleware('throttle:places');
    Route::post('/give', 'give')->middleware('throttle:form');
    Route::get('/{id}/picture', 'picture')->whereNumber('id');
    Route::post('/thanks/{id}/wall', 'wall')->whereNumber('id');
    Route::post('/thanks/{id}/seen', 'seen')->whereNumber('id');
});

Route::middleware(['auth', 'staff:ideas'])->prefix('admin/ideas')->controller(AdminIdeasController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/{id}', 'show')->whereNumber('id');
    Route::get('/{id}/picture', 'picture')->whereNumber('id');
    Route::put('/{id}/step', 'move')->whereNumber('id');
    Route::post('/{id}/same', 'same')->whereNumber('id');
    Route::post('/{id}/apart', 'apart')->whereNumber('id');
    Route::put('/{id}/score', 'score')->whereNumber('id');
    Route::post('/{id}/ship', 'ship')->whereNumber('id');
    Route::put('/readers', 'readers');
    Route::post('/{id}/live', 'live')->whereNumber('id');
});

Route::middleware(['auth', 'staff:ideas'])->prefix('admin/ideas/pack')->controller(PacksController::class)->group(function (): void {
    Route::get('/', 'create');
    Route::post('/', 'store')->middleware('throttle:form');
    Route::get('/{id}', 'download')->whereNumber('id');
});

Route::middleware('module:ideas.wall')->controller(WallController::class)->group(function (): void {
    Route::get('/thanks', 'index');
    Route::get('/thanks/{token}', 'show')->where('token', '[a-z0-9]{10}');
});
