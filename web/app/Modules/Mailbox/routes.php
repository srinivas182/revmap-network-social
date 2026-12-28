<?php

declare(strict_types=1);

use App\Modules\Mailbox\MailController;
use App\Modules\Mailbox\ReportsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'module:module.mailbox'])->prefix('mail')->controller(MailController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/people', 'people')->middleware('throttle:places');
    Route::get('/people/{id}', 'person')->whereNumber('id')->middleware('throttle:places');
    Route::get('/files/{id}', 'download')->whereNumber('id');
    Route::get('/{id}', 'show')->whereNumber('id');
    Route::post('/', 'store')->middleware('throttle:form');
    Route::put('/', 'change');
    Route::post('/{id}/report', 'report')->whereNumber('id')->middleware('throttle:form');
});

Route::middleware(['auth', 'staff:support'])->prefix('admin/mail-reports')->controller(ReportsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::put('/{id}', 'decide')->whereNumber('id');
});
