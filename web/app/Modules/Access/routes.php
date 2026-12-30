<?php

declare(strict_types=1);

use App\Modules\Access\AppLinks;
use App\Modules\Access\CloseController;
use App\Modules\Access\IntroducerLink;
use App\Modules\Access\JoinController;
use App\Modules\Access\OtherAccountController;
use App\Modules\Access\SecurityController;
use App\Modules\Access\SignInController;
use App\Modules\Access\WasItYouController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::controller(SignInController::class)->prefix('login')->group(function (): void {
        Route::get('/', 'show')->name('login');
        Route::post('/', 'start')->middleware('throttle:form');
        Route::post('/way', 'choose')->middleware('throttle:form');
        Route::post('/answer', 'answer')->middleware('throttle:form');
        Route::post('/restart', 'restart');
    });

    Route::controller(JoinController::class)->prefix('join')->group(function (): void {
        Route::get('/', 'show')->name('join');
        Route::post('/by', 'other')->middleware('throttle:form');
        Route::post('/', 'start')->middleware('throttle:form');
        Route::post('/again', 'again')->middleware('throttle:form');
        Route::post('/change', 'change');
        Route::post('/code', 'finish')->middleware('throttle:form');
    });
});

Route::middleware(['guest', 'throttle:form'])->controller(OtherAccountController::class)->prefix('sign-in-with/{provider}')->group(function (): void {
    Route::get('/', 'go');
    Route::get('/back', 'back');
});

Route::redirect('/register', '/join');
Route::redirect('/admin/sign-in', '/login');
Route::get('/r/{code}', IntroducerLink::class)->where('code', '[A-Za-z0-9]{8}')->name('introducer');
Route::post('/sign-out', [SignInController::class, 'destroy'])->middleware('auth')->name('sign-out');

// Opened from an email, also on a phone that is not signed in.
Route::controller(WasItYouController::class)->prefix('was-this-you/{token}')->where(['token' => '[A-Za-z0-9]{48}'])->middleware('throttle:form')->group(function (): void {
    Route::get('/', 'show');
    Route::post('/', 'answer');
});

Route::get('/close-account', [CloseController::class, 'show']);

Route::middleware('auth')->prefix('account')->controller(SecurityController::class)->group(function (): void {
    Route::get('/protect', 'protect')->name('protect');
    Route::get('/security', 'show')->name('security');
    Route::get('/confirm', 'confirm');
    Route::post('/confirm/send', 'sendConfirm')->middleware('throttle:form');
    Route::post('/confirm', 'storeConfirm');
    Route::middleware('recent')->group(function (): void {
        Route::put('/password', 'password');
        Route::put('/two-step', 'twoStep');
        Route::post('/authenticator', 'startApp');
        Route::post('/authenticator/code', 'finishApp')->middleware('throttle:form');
        Route::delete('/authenticator', 'dropApp');
        Route::post('/backup-codes', 'backupCodes')->middleware('throttle:form');
        Route::post('/close', [CloseController::class, 'close'])->middleware('throttle:form');
        Route::post('/phone', 'phone')->middleware('throttle:form');
        Route::delete('/other-accounts/{provider}', [OtherAccountController::class, 'drop']);
        Route::delete('/devices', 'endOthers');
        Route::delete('/devices/{id}', 'endDevice');
    });
    Route::post('/phone/code', 'phoneCode')->middleware('throttle:form');
});

// Tells iPhone and Android that our app may open these addresses.
Route::get('/.well-known/apple-app-site-association', [AppLinks::class, 'apple']);
Route::get('/.well-known/assetlinks.json', [AppLinks::class, 'android']);
