<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'module:assistant.tools', 'role:buyer,seller,socialiser,community,agent,agency,staff,property-manager,buyers-agent,advertiser'])->prefix('ai-credits')->controller(CreditsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/buy', 'buy')->middleware('throttle:form');
    Route::post('/more', 'more')->middleware('throttle:form');
    Route::put('/people/{person}', 'limit')->whereNumber('person');
});

Route::prefix('assistant')->controller(AskController::class)->group(function (): void {
    Route::post('/ask', 'ask')->middleware(['module:assistant.ask', 'throttle:ask']);
    Route::post('/hear', VoiceController::class)->middleware(['module:assistant.ask', 'throttle:voice']);
    Route::post('/do', 'do')->middleware(['auth', 'module:assistant.ask', 'throttle:form']);
    Route::post('/answers/{id}', 'vote')->whereNumber('id')->middleware(['module:assistant.ask', 'throttle:form']);
    Route::post('/saved-time', 'savedTime')->middleware(['auth', 'throttle:form']);
});

Route::middleware('module:assistant.calls')->group(function (): void {
    Route::controller(CallController::class)->group(function (): void {
        Route::get('/assistant/who', 'who')->middleware('throttle:places');
        Route::get('/assistant/agents', 'agents')->middleware('throttle:places');
        Route::get('/assistant/calls/{kind}/{id}', 'show')->whereIn('kind', ['home', 'agent', 'sre'])->whereNumber('id')->middleware('throttle:form');
        Route::post('/assistant/calls/{kind}/{id}', 'book')->whereIn('kind', ['home', 'agent', 'sre'])->whereNumber('id')->middleware('throttle:form');
        Route::get('/call/{token}', 'page')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:places');
        Route::get('/call/{token}/calendar.ics', 'calendar')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:places');
        Route::post('/call/{token}/cancel', 'cancel')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:form');
    });
    Route::middleware('auth')->prefix('my-assistant')->controller(MyAssistantController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::put('/hours', 'hours');
        Route::post('/answers', 'answer');
        Route::post('/skip/{id}', 'skip')->whereNumber('id');
        Route::put('/answers/{id}', 'change')->whereNumber('id');
        Route::delete('/answers/{id}', 'drop')->whereNumber('id');
        Route::post('/calls/{id}/cancel', 'cancel')->whereNumber('id');
    });
});

Route::middleware(['auth', 'staff:assistant'])->prefix('admin/ai')->controller(AdminCreditsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/answers', [AdminAnswersController::class, 'index']);
    Route::put('/answers', [AdminAnswersController::class, 'change']);
    Route::post('/{id}', 'add')->whereNumber('id')->middleware('recent');
});
