<?php

declare(strict_types=1);

use App\Modules\Inbox\AdminHelpController;
use App\Modules\Inbox\GuestController;
use App\Modules\Inbox\HelpController;
use App\Modules\Inbox\Inbound;
use App\Modules\Inbox\InboxController;
use App\Modules\Inbox\MembersController;
use App\Modules\Inbox\RepliesController;
use App\Modules\Inbox\ReportsController;
use App\Modules\Inbox\SupportController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::get('/enquiries/chats', [InboxController::class, 'enquiries'])->middleware(['auth', 'role:agent,agency,staff,property-manager,buyers-agent,advertiser,buyer,socialiser']);

Route::middleware('auth')->prefix('messages')->group(function (): void {
    Route::controller(MembersController::class)->group(function (): void {
        Route::get('/people', 'find')->middleware('throttle:places');
        Route::get('/people/{id}', 'one')->whereNumber('id')->middleware('throttle:places');
        Route::post('/people/{id}', 'write')->whereNumber('id')->middleware('throttle:form');
        Route::put('/open', 'choose');
    });
    Route::controller(InboxController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::get('/files/{id}', 'download')->whereNumber('id');
        Route::get('/{id}', 'show')->whereNumber('id');
        Route::get('/{id}/news', 'news')->whereNumber('id')->middleware('throttle:chat-news');
        Route::post('/{id}', 'send')->whereNumber('id')->middleware('throttle:chat');
        Route::put('/{id}/done', 'done')->whereNumber('id');
        Route::put('/{id}/block', 'block')->whereNumber('id');
        Route::post('/{id}/report', 'report')->whereNumber('id')->middleware('throttle:form');
        Route::post('/{id}/draft', 'draft')->whereNumber('id')->middleware('throttle:form');
    });

    Route::middleware('role:agent,agency,staff,property-manager,buyers-agent,advertiser')->prefix('replies')->controller(RepliesController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::post('/', 'save')->middleware('throttle:form');
        Route::put('/{id}', 'save')->whereNumber('id');
        Route::delete('/{id}', 'drop')->whereNumber('id');
    });
});

Route::prefix('talk/{id}/{key}')->controller(GuestController::class)->whereNumber('id')->where(['key' => '[0-9a-f]{32}'])->group(function (): void {
    Route::get('/', 'show')->middleware('throttle:form');
    Route::get('/news', 'news')->middleware('throttle:chat-news');
    Route::post('/', 'send')->middleware('throttle:chat');
    Route::get('/files/{file}', 'download')->whereNumber('file')->middleware('throttle:form');
});

// Brevo has no session. The long key in the address is the proof.
Route::post('/hooks/email/{key}', Inbound::class)->where('key', '[0-9a-f]{40}')->middleware('throttle:machines')->withoutMiddleware(PreventRequestForgery::class);

Route::middleware('module:support.on')->group(function (): void {
    Route::prefix('help')->controller(HelpController::class)->group(function (): void {
        Route::get('/', 'index')->middleware('throttle:form');
        Route::get('/find', 'find')->middleware('throttle:form');
        Route::post('/ask', 'ask')->middleware('throttle:form');
        Route::get('/{slug}', 'show')->where('slug', '[a-z0-9-]{1,90}');
        Route::post('/{slug}/vote', 'vote')->where('slug', '[a-z0-9-]{1,90}')->middleware('throttle:form');
    });

    Route::middleware(['auth', 'staff:support'])->prefix('admin')->group(function (): void {
        Route::prefix('support')->controller(SupportController::class)->group(function (): void {
            Route::get('/', 'index');
            Route::get('/{id}', 'show')->whereNumber('id');
            Route::get('/{id}/news', 'news')->whereNumber('id')->middleware('throttle:chat-news');
            Route::post('/{id}', 'send')->whereNumber('id')->middleware('throttle:chat');
            Route::put('/{id}', 'change')->whereNumber('id');
            Route::post('/{id}/draft', 'draft')->whereNumber('id')->middleware('throttle:form');
        });
        Route::get('/support/reports', [ReportsController::class, 'index']);
        Route::put('/support/reports/{id}', [ReportsController::class, 'decide'])->whereNumber('id');
        Route::prefix('help')->controller(AdminHelpController::class)->group(function (): void {
            Route::get('/', 'index');
            Route::post('/look', 'look');
            Route::post('/', 'save');
            Route::put('/{id}', 'save')->whereNumber('id');
        });
    });
});
