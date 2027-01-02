<?php

declare(strict_types=1);

use App\Modules\People\AgenciesController;
use App\Modules\People\ApprovalsController;
use App\Modules\People\ChecksController;
use App\Modules\People\HomeController;
use App\Modules\People\InvitationController;
use App\Modules\People\PeopleController;
use App\Modules\People\ProfileController;
use App\Modules\People\RolesController;
use App\Modules\People\StaffController;
use App\Modules\People\TeamController;
use Illuminate\Support\Facades\Route;

Route::get('/invite/{token}', [InvitationController::class, 'show'])->middleware('throttle:form');
Route::post('/invite/{token}', [InvitationController::class, 'accept'])->middleware('throttle:form');

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', HomeController::class)->name('dashboard');
    Route::get('/roles', [RolesController::class, 'index']);
    Route::post('/roles', [RolesController::class, 'store'])->middleware('throttle:form');
    Route::delete('/roles/{id}', [RolesController::class, 'drop'])->whereNumber('id');
    Route::post('/roles/switch', [RolesController::class, 'switch']);
    Route::post('/roles/leave', [RolesController::class, 'leave']);

    Route::controller(ChecksController::class)->group(function (): void {
        Route::get('/checks', 'current');
        Route::get('/checks/abn', 'abn')->middleware('throttle:form');
        Route::get('/checks/{id}', 'show')->whereNumber('id');
        Route::get('/checks/agencies', 'agencies')->middleware('throttle:places');
        Route::post('/checks/{id}/agency', 'agency')->whereNumber('id')->middleware('throttle:form');
        Route::delete('/checks/{id}/agency', 'noAgency')->whereNumber('id');
        Route::post('/checks/{id}', 'store')->whereNumber('id')->middleware('throttle:form');
        Route::get('/documents/{id}', 'document');
    });

    // Everyone has a profile. Only for some it is also a page that the public sees.
    Route::prefix('profile')->controller(ProfileController::class)->group(function (): void {
        Route::get('/', 'edit');
        Route::post('/', 'update');
        Route::post('/agency', 'updateAgency');
        Route::post('/words', 'words')->middleware('throttle:form');
        Route::post('/line', 'line')->middleware('throttle:form');
        Route::put('/signature', 'signature');
    });

    Route::middleware(['role:agency,agent,staff', 'can-do:team', 'approved'])->prefix('team')->controller(TeamController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::post('/invitations', 'invite')->middleware('throttle:form');
        Route::delete('/invitations/{id}', 'endInvitation')->whereNumber('id');
        Route::post('/asked/{id}', 'answer')->whereNumber('id');
        Route::post('/kits', 'keepKit')->middleware('throttle:form');
        Route::delete('/kits/{id}', 'dropKit')->whereNumber('id');
        Route::post('/offices/{id?}', 'office')->whereNumber('id');
        Route::delete('/offices/{id}', 'closeOffice')->whereNumber('id');
        Route::post('/{id}/stay', 'stay')->whereNumber('id');
        Route::put('/{id}', 'allow')->whereNumber('id');
        Route::delete('/{id}', 'remove')->whereNumber('id');
    });
});

Route::middleware(['auth', 'staff:approvals'])->prefix('admin/approvals')->controller(ApprovalsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/{id}', 'show')->whereNumber('id');
    Route::post('/{id}', 'decide')->whereNumber('id');
    Route::post('/{id}/register', 'again')->whereNumber('id')->middleware('throttle:form');
    Route::post('/{id}/abn-search', 'search')->whereNumber('id')->middleware('throttle:form');
});

Route::get('/admin/agencies', AgenciesController::class)->middleware(['auth', 'staff:people']);

Route::middleware(['auth', 'staff:people'])->prefix('admin/people')->controller(PeopleController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/{user}', 'show')->whereNumber('user');
    Route::post('/{user}', 'update')->whereNumber('user')->middleware('recent');
    Route::post('/roles/{id}', 'role')->whereNumber('id')->middleware('recent');
});

Route::middleware(['auth', 'staff:team'])->prefix('admin/team')->controller(StaffController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::middleware('recent')->group(function (): void {
        Route::post('/', 'store');
        Route::post('/kits', 'keepKit');
        Route::delete('/kits/{id}', 'dropKit')->whereNumber('id');
        Route::put('/{user}', 'update')->whereNumber('user');
        Route::delete('/{user}', 'destroy')->whereNumber('user');
    });
});
