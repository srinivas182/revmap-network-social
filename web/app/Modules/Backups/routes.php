<?php

declare(strict_types=1);

use App\Modules\Backups\BackupsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'staff:backups'])->prefix('admin/backups')->controller(BackupsController::class)->group(function (): void {
    Route::get('/', 'index')->name('backups.index');
    Route::post('/', 'store')->middleware('throttle:form')->name('backups.store');
});
