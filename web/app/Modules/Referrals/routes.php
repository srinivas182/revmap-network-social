<?php

declare(strict_types=1);

use App\Modules\Referrals\AdminReferralsController;
use App\Modules\Referrals\ReferController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('refer')->controller(ReferController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/agents', 'agents')->middleware('throttle:places');
    Route::post('/', 'store')->middleware('throttle:form');
    Route::put('/{id}/answer', 'answer')->whereNumber('id');
    Route::put('/{id}/home', 'home')->whereNumber('id');
});

Route::middleware(['auth', 'staff:people'])->prefix('admin/referrals')->controller(AdminReferralsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::put('/{id}/offer', 'offer')->whereNumber('id');
    Route::put('/{id}/end', 'end')->whereNumber('id');
});
