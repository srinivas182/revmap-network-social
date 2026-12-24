<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Messages\AlertsController;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('alerts')->controller(AlertsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/count', 'count');
    Route::get('/{id}', 'open')->whereNumber('id');
    Route::post('/read', 'read');
    Route::put('/choices', 'choose');
});

// Everyone listens to their own line only.
Broadcast::routes(['middleware' => ['web', 'auth']]);
Broadcast::channel('person.{id}', fn (User $user, int $id): bool => $user->id === $id);
