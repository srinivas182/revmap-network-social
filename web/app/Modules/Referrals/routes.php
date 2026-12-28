<?php

declare(strict_types=1);

use App\Modules\Referrals\AdminReferralsController;
use App\Modules\Referrals\BonusController;
use App\Modules\Referrals\ReferController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('refer')->controller(ReferController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/agents', 'agents')->middleware('throttle:places');
    Route::post('/', 'store')->middleware('throttle:form');
    Route::put('/{id}/answer', 'answer')->whereNumber('id');
    Route::put('/{id}/home', 'home')->whereNumber('id');
    Route::post('/{id}/listing', 'listing')->whereNumber('id')->middleware('role:agent,agency,property-manager');
});

Route::middleware(['auth', 'staff:money'])->prefix('admin/seller-bonus')->controller(BonusController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::put('/', 'save')->middleware('recent');
});

Route::middleware(['auth', 'staff:people'])->prefix('admin/referrals')->controller(AdminReferralsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::put('/{id}/offer', 'offer')->whereNumber('id');
    Route::put('/{id}/end', 'end')->whereNumber('id');
});
