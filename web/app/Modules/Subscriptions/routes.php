<?php

declare(strict_types=1);

use App\Modules\Subscriptions\AdminController;
use App\Modules\Subscriptions\SubscriptionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'module:module.subscriptions', 'role:agent,agency,staff,buyers-agent,property-manager,advertiser'])->prefix('subscription')->controller(SubscriptionController::class)->group(function (): void {
    Route::get('/', 'show');
    Route::post('/', 'start')->middleware(['approved', 'throttle:form']);
    Route::put('/', 'stop');
    Route::put('/next', 'next');
});

Route::middleware(['auth', 'staff:money'])->prefix('admin/subscriptions')->controller(AdminController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/plans', 'plan')->middleware('recent');
    Route::put('/plans/{id}', 'plan')->whereNumber('id')->middleware('recent');
    Route::put('/levels', 'levels')->middleware('recent');
    Route::post('/{id}/days', 'days')->whereNumber('id');
});
