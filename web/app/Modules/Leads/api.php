<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Modules\Leads\Api\LeadShape;
use App\Modules\Leads\Api\LeadsShape;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:access.app', 'module:leads.on'])->group(function (): void {
    Route::get('/ask/{kind}/{id}', [AskController::class, 'show'])->whereIn('kind', ['home', 'agent'])->whereNumber('id')->middleware('throttle:form');
    Route::post('/ask/{kind}/{id}', [AskController::class, 'store'])->whereIn('kind', ['home', 'agent'])->whereNumber('id')->middleware('throttle:form');

    Route::middleware(['auth', 'role:agent,agency,staff,property-manager,buyers-agent,advertiser', 'can-do:leads'])->prefix('leads')->controller(LeadsController::class)->group(function (): void {
        // The app shows who asked. The leads that an agent brought have their own list.
        Route::get('/', 'enquiries')->middleware('shape:'.LeadsShape::class);
        Route::get('/own', 'index')->middleware('shape:'.LeadsShape::class);
        Route::get('/{id}', 'show')->whereNumber('id')->middleware('shape:'.LeadShape::class);
        Route::put('/{id}/stage', 'move')->whereNumber('id');
        Route::post('/{id}/note', 'note')->whereNumber('id');
        Route::post('/{id}/called', [CallsController::class, 'called'])->whereNumber('id');
        Route::post('/{id}/email', 'email')->whereNumber('id')->middleware('throttle:form');
        Route::put('/{id}/reminder', 'remind')->whereNumber('id');
    });
});
