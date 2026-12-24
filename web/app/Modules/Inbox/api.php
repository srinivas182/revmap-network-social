<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Modules\Inbox\Api\NewsShape;
use App\Modules\Inbox\Api\TalksShape;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:access.app', 'auth'])->prefix('talks')->controller(InboxController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('shape:'.TalksShape::class);
    Route::get('/files/{id}', 'download')->whereNumber('id');
    Route::get('/{id}', 'show')->whereNumber('id')->middleware('shape:'.TalksShape::class);
    Route::get('/{id}/news', 'news')->whereNumber('id')->middleware(['throttle:chat-news', 'shape:'.NewsShape::class]);
    Route::post('/{id}', 'send')->whereNumber('id')->middleware(['throttle:chat', 'shape:'.NewsShape::class]);
    Route::put('/{id}/done', 'done')->whereNumber('id');
    Route::put('/{id}/block', 'block')->whereNumber('id');
    Route::post('/{id}/report', 'report')->whereNumber('id')->middleware('throttle:form');
});
