<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use Illuminate\Support\Facades\Route;

Route::prefix('calculators')->controller(CalculatorsController::class)->group(function (): void {
    Route::get('/', 'show');
    Route::get('/duty', 'duty')->middleware('throttle:places');
    Route::get('/homes', 'homes')->middleware('throttle:places');
    Route::get('/fees', 'fees')->middleware('throttle:places');
});

Route::middleware(['auth', 'module:tools.checks'])->group(function (): void {
    Route::controller(HomesController::class)->prefix('my-homes')->group(function (): void {
        Route::post('/own/{card}', 'own')->whereNumber('card')->middleware('throttle:form');
        Route::get('/', 'index');
        Route::post('/', 'add')->middleware('throttle:form');
        Route::put('/{id}', 'update')->whereNumber('id')->middleware('throttle:form');
        Route::delete('/{id}', 'remove')->whereNumber('id')->middleware('throttle:form');
    });
    Route::controller(ChecksController::class)->group(function (): void {
        Route::get('/compare', 'compare');
        Route::get('/home-check/photos/{key}', 'photo')->whereUuid('key');
        Route::delete('/home-check/photos/{key}', 'dropPhoto')->whereUuid('key')->middleware('throttle:form');
        // "12" is a listing, "s5" a home that is not on SRE.
        Route::prefix('home-check/{at}')->where(['at' => 's?[0-9]{1,10}'])->group(function (): void {
            Route::get('/', 'show');
            Route::put('/', 'save')->middleware('throttle:places');
            Route::post('/invite', 'invite')->middleware('throttle:form');
            Route::post('/hear', 'hear')->middleware('throttle:form');
            Route::post('/photos', 'addPhoto')->middleware('throttle:places');
            Route::post('/tell', 'tell')->middleware('throttle:form');
        });
    });
});

Route::middleware(['auth', 'staff:pages'])->prefix('admin/duty')->controller(AdminDutyController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::put('/{id}', 'update')->whereNumber('id');
});

Route::get('/admin/assessments', [AdminRatedController::class, 'index'])->middleware(['auth', 'staff:listings', 'module:tools.checks']);
