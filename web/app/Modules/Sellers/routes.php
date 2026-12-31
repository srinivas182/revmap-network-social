<?php

declare(strict_types=1);

use App\Modules\Sellers\AdminController;
use App\Modules\Sellers\AgentController;
use App\Modules\Sellers\FollowController;
use App\Modules\Sellers\SellController;
use Illuminate\Support\Facades\Route;

Route::get('/sell/stop/{id}', [FollowController::class, 'stop'])->whereNumber('id')->middleware('signed')->name('sellers.stop');

// Whoever is new comes here from the email first, and joins as a seller.
Route::get('/sell/join/{token}', [FollowController::class, 'invitation'])->where('token', '[A-Za-z0-9]{40}')->middleware(['module:module.sellers', 'throttle:places']);

Route::middleware(['auth', 'module:module.sellers'])->group(function (): void {
    // Anyone may accept an invitation. It adds the role of seller.
    Route::prefix('sell/join/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->controller(FollowController::class)->group(function (): void {
        Route::post('/', 'join')->middleware('throttle:form');
    });

    Route::middleware('role:seller')->prefix('sell')->group(function (): void {
        Route::controller(SellController::class)->group(function (): void {
            Route::get('/', 'index');
            Route::get('/cards/new', 'create');
            Route::post('/cards', 'store')->middleware('throttle:form');

            Route::prefix('cards/{id}')->whereNumber('id')->group(function (): void {
                Route::get('/', 'show');
                Route::get('/edit', 'edit');
                Route::put('/', 'update');
                Route::delete('/', 'destroy');
                Route::post('/proof', 'prove')->middleware('throttle:form');
                Route::post('/costs', 'costs')->middleware('throttle:places');
                Route::post('/package', 'buy')->middleware('throttle:form');
                Route::post('/package/back', 'giveBack')->middleware('throttle:form');
                Route::post('/package/stop', 'stop')->middleware('throttle:form');
                Route::post('/alone', 'alone')->middleware('throttle:form');
                Route::get('/agents', 'agents')->middleware('throttle:places');
                Route::post('/ask', 'ask')->middleware('throttle:form');
            });

            Route::prefix('asks/{id}')->whereNumber('id')->middleware('throttle:form')->group(function (): void {
                Route::post('/drop', 'drop');
                Route::post('/choose', 'choose');
                Route::post('/leave', 'leave');
            });
        });

        Route::prefix('homes/{id}')->whereNumber('id')->controller(FollowController::class)->group(function (): void {
            Route::get('/', 'show');
            Route::post('/report', 'report')->middleware('throttle:form');
            Route::post('/stop', 'end')->middleware('throttle:form');
        });
    });

    Route::middleware(['role:agent,agency,staff', 'can-do:listings'])->prefix('sellers')->controller(AgentController::class)->group(function (): void {
        Route::get('/', 'index');

        Route::prefix('asks/{id}')->whereNumber('id')->middleware(['approved', 'throttle:form'])->group(function (): void {
            Route::post('/answer', 'answer');
            Route::post('/refuse', 'refuse');
            Route::post('/release', 'release');
        });

        Route::prefix('home/{id}')->whereNumber(['id', 'seller'])->group(function (): void {
            Route::get('/', 'owner');
            Route::post('/invite', 'invite')->middleware(['approved', 'throttle:form']);
            Route::delete('/people/{seller}', 'remove');
            Route::put('/', 'settings')->middleware('throttle:places');
            Route::post('/pay', 'pay')->middleware(['approved', 'throttle:form']);
        });
    });

    Route::middleware('staff:listings')->prefix('admin/sellers')->controller(AdminController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::get('/proofs/{id}', 'show')->whereNumber('id');
        Route::get('/proofs/{id}/files/{at}', 'file')->whereNumber(['id', 'at']);
        Route::post('/proofs/{id}/again', 'reopen')->whereNumber('id')->middleware('throttle:form');
        Route::post('/proofs/{id}', 'decide')->whereNumber('id')->middleware('throttle:form');
        Route::put('/states/{state}', 'state')->where('state', '[A-Z]{2,3}')->middleware('recent');
    });
});
