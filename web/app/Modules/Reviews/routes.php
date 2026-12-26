<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use Illuminate\Support\Facades\Route;

Route::controller(ReviewsController::class)->group(function (): void {
    Route::get('/reviews/rules', 'rules');
    Route::get('/agents/{id}/reviews', 'more')->whereNumber('id')->middleware('throttle:places');
    Route::prefix('review/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->group(function (): void {
        Route::get('/', 'form');
        Route::post('/', 'write')->middleware('throttle:form');
        Route::get('/stop', 'stop')->middleware('throttle:form');
    });

    Route::middleware('auth')->prefix('reviews')->group(function (): void {
        Route::get('/', 'index');

        Route::middleware('throttle:form')->group(function (): void {
            Route::post('/invite', 'invite');
            Route::post('/{id}/reply', 'reply')->whereNumber('id');
            Route::post('/{id}/draft', 'draft')->whereNumber('id');
            Route::post('/{id}/complain', 'complain')->whereNumber('id');
        });
    });
});

Route::middleware(['auth', 'staff:support'])->prefix('admin/reviews')->controller(AdminReviewsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/{id}', 'decide')->whereNumber('id');
});
