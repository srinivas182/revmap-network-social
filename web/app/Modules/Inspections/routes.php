<?php

declare(strict_types=1);

use App\Modules\Inspections\AgentController;
use App\Modules\Inspections\Calendar;
use App\Modules\Inspections\FollowUpController;
use App\Modules\Inspections\VisitorController;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

// A calendar reads this by itself, many times a day, and cannot sign in.
Route::get('/calendar/{token}.ics', fn (Calendar $calendar, string $token): Response => response($calendar->file($token) ?? abort(404), 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Cache-Control' => 'private, max-age=300', 'X-Robots-Tag' => 'noindex']))->where('token', '[A-Za-z0-9]{40}')->middleware(['module:inspections.on', 'throttle:120,1']);

Route::middleware('module:inspections.on')->controller(VisitorController::class)->group(function (): void {
    Route::get('/book/{id}', 'show')->whereNumber('id')->middleware('throttle:60,1');
    Route::post('/book/{id}', 'book')->whereNumber('id')->middleware('throttle:form');
    Route::get('/in/{code}', 'door')->where('code', '[A-Za-z0-9]{10}')->middleware('throttle:60,1');
    // A whole family may stand behind one address of a phone network.
    Route::post('/in/{code}', 'arrive')->where('code', '[A-Za-z0-9]{10}')->middleware('throttle:40,1');
    Route::middleware('throttle:60,1')->prefix('visit/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->group(function (): void {
        Route::get('/', 'visit');
        Route::get('/calendar.ics', 'entry');
        Route::post('/change', 'change');
        Route::post('/cancel', 'cancel');
        Route::post('/feedback', 'feedback');
        Route::post('/news', 'news');
    });
    Route::get('/my-visits', 'mine')->middleware('auth');
});

Route::middleware(['auth', 'module:inspections.on', 'role:agency,agent,staff,property-manager,seller', 'can-do:inspections', 'approved'])->prefix('inspections')->group(function (): void {
    Route::controller(FollowUpController::class)->prefix('follow-up')->group(function (): void {
        Route::get('/', 'index');
        Route::post('/', 'send')->middleware('throttle:form');
        Route::post('/done', 'done');
        Route::post('/draft', 'draft')->middleware('throttle:form');
    });
    Route::controller(AgentController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::get('/past', 'past');
        Route::put('/hours', 'hours');
        Route::post('/calendar', 'renew');
        Route::post('/times', 'add');
        Route::put('/times/{id}', 'move')->whereNumber('id');
        Route::delete('/times/{id}', 'drop')->whereNumber('id');
        Route::get('/open/{id}', 'door')->whereNumber('id');
        Route::post('/open/{id}/visitors', 'visitor')->whereNumber('id');
        Route::post('/{id}/came', 'came')->whereNumber('id');
        Route::post('/{id}/confirm', 'confirm')->whereNumber('id');
        Route::post('/{id}/cancel', 'cancel')->whereNumber('id');
    });
});
