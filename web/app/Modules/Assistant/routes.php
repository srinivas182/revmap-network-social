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

Route::prefix('assistant')->controller(AskController::class)->group(function (): void {
    Route::post('/ask', 'ask')->middleware(['module:assistant.ask', 'throttle:ask']);
    Route::post('/answers/{id}', 'vote')->whereNumber('id')->middleware(['module:assistant.ask', 'throttle:form']);
    Route::post('/saved-time', 'savedTime')->middleware(['auth', 'throttle:form']);
});

Route::middleware(['auth', 'staff:assistant'])->prefix('admin/ai')->controller(AdminCreditsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/answers', [AdminAnswersController::class, 'index']);
    Route::put('/answers', [AdminAnswersController::class, 'change']);
    Route::post('/{id}', 'add')->whereNumber('id')->middleware('recent');
});
