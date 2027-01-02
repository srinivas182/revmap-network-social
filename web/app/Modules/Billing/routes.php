<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

// Stripe has no session. Its signature is what proves who it is.
Route::post('/stripe/news', NewsController::class)->middleware('throttle:machines')->withoutMiddleware(PreventRequestForgery::class);

Route::get('/prices', PricesController::class)->middleware(['module:site.public', 'module:billing.on']);

Route::middleware(['auth', 'module:billing.on', 'role:agent,agency,staff,property-manager,buyers-agent,advertiser,seller,early'])->group(function (): void {
    Route::get('/publish', [PublishController::class, 'show'])->middleware('can-do:listings');
    Route::get('/publish/{id}/upgrade', [UpgradeController::class, 'show'])->whereNumber('id');
    Route::post('/publish/{id}/upgrade', [UpgradeController::class, 'store'])->whereNumber('id')->middleware(['approved', 'can-do:publish', 'throttle:form']);
    Route::get('/publish/cost', EstimateController::class)->middleware(['role:agent,agency,staff,property-manager', 'can-do:listings', 'throttle:places']);
    Route::post('/publish', [PublishController::class, 'store'])->middleware(['approved', 'can-do:publish', 'throttle:form']);
    Route::post('/publish/ask', [PublishController::class, 'ask'])->middleware(['approved', 'can-do:listings', 'throttle:form']);

    // Costs nothing, so whoever may change the home may press it.
    Route::post('/publish/seller', [PublishController::class, 'seller'])->middleware(['approved', 'can-do:listings', 'throttle:form']);
    Route::post('/publish/{id}/again', [PublishController::class, 'again'])->whereNumber('id')->middleware(['approved', 'can-do:listings', 'throttle:form']);
});

// Every role can buy something, such as Early Access, and comes back here from the bank. Each of these looks for a
// bill of this person, or of an agency whose money they may spend. No role is asked, because nobody else gets in.
Route::middleware(['auth', 'module:billing.on'])->prefix('billing')->controller(BillingController::class)->whereNumber('id')->group(function (): void {
    // Without the right to see the agency's money, these three show and change only what the person pays alone.
    Route::get('/', 'index');
    Route::put('/details', 'details');
    Route::delete('/method', 'forget')->middleware('recent');
    Route::get('/test-lender', [SettlementController::class, 'lender']);
    Route::get('/{id}', 'show');
    Route::post('/{id}/pay', 'pay')->middleware('throttle:form');
    Route::post('/{id}/refund', 'askBack')->middleware('throttle:form');
    Route::get('/{id}/done', 'done');
    Route::get('/{id}/pdf', 'paper')->middleware('throttle:form');
});

Route::middleware(['auth', 'staff:money'])->prefix('admin')->group(function (): void {
    Route::controller(AdminMoneyController::class)->prefix('money')->group(function (): void {
        Route::get('/', 'index');
        Route::get('/download', 'download');
        Route::put('/monthly', 'monthly')->middleware('recent');
        Route::get('/{id}/pdf', 'paper')->whereNumber('id');
        Route::post('/{id}/refund', 'refund')->whereNumber('id')->middleware('recent');
        Route::controller(SettlementController::class)->prefix('settlement')->middleware('recent')->group(function (): void {
            Route::post('/{id}/yes', 'yes')->whereNumber('id');
            Route::post('/{id}/no', 'no')->whereNumber('id');
            Route::post('/sent/{id}', 'sent')->whereNumber('id');
        });
        // Moves made-up days on a test server, and is not there on a live one.
        Route::post('/days/{id}', 'ahead')->whereNumber('id');
        Route::post('/asks/{id}/refuse', 'refuse')->whereNumber('id')->middleware('recent');
    });
    Route::controller(InvoicesController::class)->prefix('invoices')->group(function (): void {
        Route::get('/', 'index');
        Route::get('/download', 'download')->middleware('throttle:form');
    });
    Route::controller(PlanFormController::class)->prefix('packages/plan')->group(function (): void {
        Route::get('/early', 'early');
        Route::get('/{kind}/new', 'add')->whereIn('kind', ['early', 'offers']);
        Route::get('/{id}', 'show')->whereNumber('id');
        Route::post('/{kind}', 'store')->whereIn('kind', ['early', 'offers'])->middleware('recent');
        Route::put('/{id}', 'update')->whereNumber('id')->middleware('recent');
    });

    Route::controller(PackageFormController::class)->prefix('packages/home')->group(function (): void {
        Route::get('/new', 'show');
        Route::get('/{id}', 'show')->whereNumber('id');
        Route::post('/', 'save')->middleware('recent');
        Route::put('/{id}', 'save')->whereNumber('id')->middleware('recent');
    });
    Route::controller(AdminPackagesController::class)->prefix('packages')->group(function (): void {
        Route::get('/', 'index');
        Route::post('/', 'store')->middleware('recent');
        Route::post('/starter', 'starter')->middleware('recent');
        Route::post('/spots', 'spots')->middleware('recent');
        Route::post('/seen', 'seen')->middleware('recent');
        Route::post('/offers', 'offers')->middleware('recent');
        Route::post('/codes', 'addCode')->middleware('recent');
        Route::delete('/codes/{id}', 'endCode')->whereNumber('id')->middleware('recent');
        Route::put('/{id}', 'update')->whereNumber('id')->middleware('recent');
        Route::put('/{id}/switch', 'switch')->whereNumber('id')->middleware('recent');
        Route::post('/{id}/prices', 'price')->whereNumber('id')->middleware('recent');
    });
});
