<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Modules\Assistant\Api\AnswerShape;
use App\Modules\Assistant\Api\CallShape;
use App\Modules\Assistant\Api\MineShape;
use Illuminate\Support\Facades\Route;

Route::post('/assistant/ask', [AskController::class, 'ask'])->middleware(['module:access.app', 'module:assistant.ask', 'throttle:ask', 'shape:'.AnswerShape::class]);

Route::middleware(['module:access.app', 'module:assistant.calls'])->group(function (): void {
    Route::controller(CallController::class)->group(function (): void {
        Route::get('/assistant/who', 'who')->middleware('throttle:places');
        Route::get('/assistant/agents', 'agents')->middleware('throttle:places');
        Route::get('/assistant/calls/{kind}/{id}', 'show')->whereIn('kind', ['home', 'agent', 'sre'])->whereNumber('id')->middleware('throttle:form');
        Route::post('/assistant/calls/{kind}/{id}', 'book')->whereIn('kind', ['home', 'agent', 'sre'])->whereNumber('id')->middleware('throttle:form');
        Route::get('/call/{token}', 'page')->where('token', '[A-Za-z0-9]{40}')->middleware('shape:'.CallShape::class);
        Route::post('/call/{token}/cancel', 'cancel')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:form');
    });
    Route::middleware('auth')->prefix('my-assistant')->controller(MyAssistantController::class)->group(function (): void {
        Route::get('/', 'index')->middleware('shape:'.MineShape::class);
        Route::post('/answers', 'answer');
        Route::post('/skip/{id}', 'skip')->whereNumber('id');
        Route::post('/calls/{id}/cancel', 'cancel')->whereNumber('id');
    });
});
