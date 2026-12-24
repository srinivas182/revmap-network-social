<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'module:assistant.tools', 'role:agent,agency,staff,property-manager,buyers-agent,advertiser'])->prefix('ai-credits')->controller(CreditsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/buy', 'buy')->middleware('throttle:form');
    Route::post('/more', 'more')->middleware('throttle:form');
    Route::put('/people/{person}', 'limit')->whereNumber('person');
});

Route::middleware(['auth', 'staff:assistant'])->prefix('admin/ai')->controller(AdminCreditsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/{id}', 'add')->whereNumber('id')->middleware('recent');
});
