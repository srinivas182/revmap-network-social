<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Modules\Ledger\Api\StatementShape;
use App\Modules\Ledger\Api\WalletShape;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:access.app', 'auth', 'module:wallet.on'])->prefix('wallet')->controller(WalletController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('shape:'.WalletShape::class);
    Route::get('/{key}', 'statement')->where('key', '20\d\d(-\d\d)?')->middleware('shape:'.StatementShape::class);
});
