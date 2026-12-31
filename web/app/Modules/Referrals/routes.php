<?php

declare(strict_types=1);

use App\Modules\Referrals\AdminReferralsController;
use App\Modules\Referrals\BonusController;
use App\Modules\Referrals\LeadValuesController;
use App\Modules\Referrals\ReferController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('refer')->controller(ReferController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/agents', 'agents')->middleware('throttle:places');
    Route::get('/homes', 'homes')->middleware('throttle:places');
    Route::get('/waiting', 'waiting');
    Route::get('/table', 'table')->middleware('throttle:form');
    Route::get('/value', 'value')->middleware('role:agent');
    Route::put('/value', 'keep')->middleware('role:agent');
    Route::post('/', 'store')->middleware(['agency-may:leads.by-agency', 'throttle:form']);
    Route::post('/{id}/code', 'code')->whereNumber('id')->middleware('throttle:form');
    Route::post('/{id}/again', 'again')->whereNumber('id')->middleware('throttle:form');
    Route::put('/{id}/agent', 'choose')->whereNumber('id')->middleware('throttle:form');
    Route::delete('/{id}', 'drop')->whereNumber('id');
    Route::put('/{id}/answer', 'answer')->whereNumber('id');
    Route::put('/{id}/done', 'done')->whereNumber('id');
    Route::put('/{id}/home', 'home')->whereNumber('id');
    Route::post('/{id}/listing', 'listing')->whereNumber('id')->middleware('role:agent,agency,property-manager');
});

Route::middleware(['auth', 'staff:money'])->prefix('admin/seller-bonus')->controller(BonusController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::put('/', 'save')->middleware('recent');
});
Route::middleware(['auth', 'staff:money'])->prefix('admin/tenant-bonus')->controller(BonusController::class)->group(function (): void {
    Route::get('/', 'tenant');
    Route::put('/', 'saveTenant')->middleware('recent');
});

Route::middleware(['auth', 'staff:people'])->prefix('admin/lead-values')->controller(LeadValuesController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::put('/{id}', 'save')->whereNumber('id');
});

Route::middleware(['auth', 'staff:people'])->prefix('admin/referrals')->controller(AdminReferralsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/table', 'table')->middleware('throttle:form');
    Route::put('/{id}/offer', 'offer')->whereNumber('id');
    Route::put('/{id}/end', 'end')->whereNumber('id');
});
