<?php

declare(strict_types=1);

namespace App\Modules\Site;

use Illuminate\Support\Facades\Route;

$pages = implode('|', array_column(SitePage::cases(), 'value'));

Route::get('/', [FrontController::class, 'home'])->name('home');
// People agree to these when they join, so they are always here.
Route::get('/{page}', [FrontController::class, 'page'])->where('page', $pages);
Route::get('/robots.txt', [RobotsController::class, 'robots']);

Route::middleware('module:site.public')->group(function (): void {
    Route::get('/for/{who}', [FrontController::class, 'people'])->whereIn('who', FrontController::PEOPLE);
    Route::get('/property/{slug}', [PropertyController::class, 'show'])->where('slug', '[a-z0-9-]{1,250}');
    Route::get('/agent/{slug}', [PeopleController::class, 'agent'])->where('slug', '[a-z0-9-]{1,250}');
    Route::get('/agency/{slug}', [PeopleController::class, 'agency'])->where('slug', '[a-z0-9-]{1,250}');
    Route::get('/suburb/{slug}', [PeopleController::class, 'suburb'])->where('slug', '[a-z0-9-]{1,160}');
    Route::get('/school/{slug}', SchoolController::class)->where('slug', '[a-z0-9-]{1,230}');
    Route::get('/agents', [PeopleController::class, 'agents']);
    Route::get('/agents/compare', [PeopleController::class, 'compare']);
    Route::controller(RobotsController::class)->group(function (): void {
        Route::get('/llms.txt', 'llms');
        Route::get('/sitemap.xml', 'index');
        Route::get('/sitemaps/pages.xml', 'pages');
        Route::get('/sitemaps/people.xml', 'people');
        Route::get('/sitemaps/stays.xml', 'stays');
        Route::get('/sitemaps/homes-{after}.xml', 'homes')->whereNumber('after');
    });
});

Route::middleware(['auth', 'staff:pages'])->prefix('admin/pages')->controller(AdminPagesController::class)->group(function () use ($pages): void {
    Route::get('/', 'index');
    Route::post('/look', 'look');
    Route::get('/{page}', 'edit')->where('page', $pages);
    Route::put('/{page}', 'update')->where('page', $pages);
});
