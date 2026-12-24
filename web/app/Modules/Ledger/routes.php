<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'module:wallet.on'])->prefix('wallet')->controller(WalletController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/{key}', 'statement')->where('key', '20\d\d(-\d\d)?');
    Route::get('/{key}/pdf', 'pdf')->where('key', '20\d\d(-\d\d)?')->middleware('throttle:form');
    Route::get('/{key}/table', 'table')->where('key', '20\d\d(-\d\d)?')->middleware('throttle:form');
});

Route::middleware(['auth', 'staff:money'])->prefix('admin/ledger')->controller(AdminLedgerController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/table', 'table')->middleware('recent');
    Route::get('/owed', 'owed')->middleware('recent');
    Route::post('/correct', 'correct')->middleware('recent');
});
