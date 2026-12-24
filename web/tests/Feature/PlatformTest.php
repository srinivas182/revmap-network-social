<?php

declare(strict_types=1);

use App\Models\User;
use App\Platform\Audit\Audit;
use App\Platform\Audit\AuditEntry;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('shows the front door with safe headers', function (): void {
    $this->get('/')->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($this->get('/')->headers->get('Content-Security-Policy'))->toContain("object-src 'none'");
});

it('shows a friendly page for a wrong address', function (): void {
    $this->get('/nothing-here')->assertNotFound()->assertInertia(fn ($page) => $page->component('error')->where('status', 404));
});

it('opens a feature one group at a time', function (): void {
    $features = app(Features::class);
    $key = 'module.design-guide';
    $visitor = null;
    $member = User::factory()->create();
    $pilot = User::factory()->pilot()->create();
    $team = staff();
    $who = fn (): array => array_map(fn ($user): bool => $features->enabled($key, $user), [$visitor, $member, $pilot, $team]);

    $features->change($key, Audience::Off, 'Test');
    expect($who())->toBe([false, false, false, false]);
    $features->change($key, Audience::Team, 'Test');
    expect($who())->toBe([false, false, false, true]);
    $features->change($key, Audience::Pilot, 'Test');
    expect($who())->toBe([false, false, true, true]);
    $features->change($key, Audience::Everyone, 'Test');
    expect($who())->toBe([true, true, true, true]);
});

it('never lets history be changed or deleted', function (string $sql): void {
    $entry = app(Audit::class)->record('test.done', 'test');

    // A savepoint keeps the test's own transaction usable after the refusal.
    expect(fn () => DB::transaction(fn () => DB::statement($sql, str_contains($sql, '?') ? [$entry->id] : [])))->toThrow(QueryException::class);
    expect(AuditEntry::query()->find($entry->id)?->action)->toBe('test.done');
})->with([
    "update audit_log set action = 'changed' where id = ?",
    'delete from audit_log where id = ?',
    'truncate audit_log',
]);
