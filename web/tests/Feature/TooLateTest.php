<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Route::middleware('web')->post('/try/{status}', fn (int $status) => abort($status, $status === 410 ? 'This link has ended.' : ''));
});

it('sends someone back with plain words when they were a moment too late', function (int $status, string $words): void {
    // Without this, a bare page with a number would cover the screen.
    $this->withHeaders(['X-Inertia' => 'true', 'Referer' => url('/prices')])->post("/try/{$status}")->assertRedirect(url('/prices'))->assertSessionHas('message', $words);
    $this->flushHeaders()->postJson("/try/{$status}")->assertStatus($status);
})->with([[409, 'Something changed here in the meantime. This is how it is now.'], [410, 'This link has ended.'], [422, 'Something changed here in the meantime. This is how it is now.']]);
