<?php

declare(strict_types=1);

use App\Modules\Messages\AlertsController;
use App\Modules\Messages\LettersController;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('alerts')->controller(AlertsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/count', 'count');
    Route::get('/{id}', 'open')->whereNumber('id');
    Route::post('/read', 'read');
    Route::put('/choices', 'choose');
});

Route::get('/news/{id}/stop', [LettersController::class, 'stop'])->whereNumber('id')->middleware('signed')->name('news.stop');

Route::middleware(['auth', 'staff:pages'])->prefix('admin/emails')->controller(LettersController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::get('/people', 'people');
    Route::post('/preview', 'preview')->middleware('throttle:120,1');
    Route::post('/test', 'test')->middleware('throttle:form');
    Route::post('/picture', 'picture')->middleware('throttle:form');
    Route::post('/draft', 'draft')->middleware('throttle:form');

    Route::prefix('{key}')->where(['key' => '[a-z]{2,20}\.[a-z0-9-]{1,30}'])->group(function (): void {
        Route::get('/', 'show');
        Route::get('/edit', 'edit');
        Route::put('/', 'save');
        Route::delete('/', 'destroy');
        Route::post('/back', 'back');
        Route::post('/send', 'send')->middleware('throttle:form');
    });
});

// Everyone listens to their own line only.
Broadcast::routes(['middleware' => ['web', 'auth']]);
// Who may listen stands in MessagesModule::boot: a server keeps its routes ready made, and then this file is not read.
