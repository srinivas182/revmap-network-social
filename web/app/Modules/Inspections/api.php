<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Modules\Inspections\Api\DoorShape;
use App\Modules\Inspections\Api\VisitShape;
use App\Modules\Inspections\Api\VisitsShape;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:access.app', 'module:inspections.on'])->controller(VisitorController::class)->group(function (): void {
    Route::get('/homes/{id}/book', 'show')->whereNumber('id')->middleware('throttle:60,1');
    Route::post('/homes/{id}/book', 'book')->whereNumber('id')->middleware('throttle:form');
    Route::get('/in/{code}', 'door')->where('code', '[A-Za-z0-9]{10}')->middleware(['throttle:60,1', 'shape:'.DoorShape::class]);
    Route::post('/in/{code}', 'arrive')->where('code', '[A-Za-z0-9]{10}')->middleware('throttle:40,1');
    Route::get('/visits', 'mine')->middleware(['auth', 'shape:'.VisitsShape::class]);
    Route::middleware('throttle:60,1')->prefix('visits/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->group(function (): void {
        Route::get('/', 'visit')->middleware('shape:'.VisitShape::class);
        Route::post('/change', 'change');
        Route::post('/cancel', 'cancel');
        Route::post('/feedback', 'feedback');
    });
});
