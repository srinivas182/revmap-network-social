<?php

declare(strict_types=1);

use App\Modules\Access\SignInController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/admin/sign-in', [SignInController::class, 'show'])->name('staff.sign-in');
    Route::post('/admin/sign-in', [SignInController::class, 'store']);
});

Route::post('/sign-out', [SignInController::class, 'destroy'])->middleware('auth')->name('sign-out');
