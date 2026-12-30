<?php

declare(strict_types=1);

namespace App\Modules\Network;

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'staff:people'])->prefix('admin/network')->controller(AdminController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/{id}', 'branch')->whereNumber('id')->middleware('throttle:places');
});

Route::middleware('auth')->prefix('network')->controller(NetworkController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/table', 'table')->middleware('throttle:form');
    Route::get('/tree', 'tree');
    Route::get('/tree/{id}', 'branch')->whereNumber('id')->middleware('throttle:places');
    Route::post('/{id}/message', 'message')->whereNumber('id')->middleware('throttle:form');
});
