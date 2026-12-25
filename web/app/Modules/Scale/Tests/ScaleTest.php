<?php

declare(strict_types=1);

use App\Modules\Scale\Kind;
use App\Modules\Scale\Trial;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

function trialFile(array $change = []): string
{
    $file = storage_path('framework/testing/trial.json');
    File::ensureDirectoryExists(dirname($file));
    File::put($file, json_encode([...['kind' => 'speed', 'place' => 'Test computer', 'homes' => 5_000_000, 'done_at' => now()->toIso8601String(), 'results' => [['name' => 'Search', 'first' => 400, 'usual' => 120, 'target' => 300, 'unit' => 'ms', 'note' => '']]], ...$change]));

    return $file;
}

it('never fills or times a real database', function (): void {
    $this->artisan('platform:load-make')->expectsOutputToContain('ends in _load')->assertFailed();
    $this->artisan('platform:load-test')->expectsOutputToContain('ends in _load')->assertFailed();
    expect(DB::table('listings')->count())->toBe(0);
});

it('works out itself whether a test passed', function (): void {
    $this->artisan('platform:trial-save', ['file' => trialFile()])->assertSuccessful();
    // The file may say it is good. We look at the numbers.
    $this->artisan('platform:trial-save', ['file' => trialFile(['kind' => 'visitors', 'people' => 400, 'results' => [['name' => 'Map', 'first' => 100, 'usual' => 481, 'target' => 300, 'unit' => 'ms', 'note' => '', 'ok' => true]]])])->assertSuccessful();
    $this->artisan('platform:trial-save', ['file' => trialFile(['kind' => 'guess'])])->assertFailed();
    $this->artisan('platform:trial-save', ['file' => trialFile(['done_at' => now()->addWeek()->toIso8601String()])])->assertFailed();

    expect(Trial::query()->orderBy('id')->get()->map(fn (Trial $one): array => [$one->kind, $one->ok])->all())->toBe([[Kind::Speed, true], [Kind::Visitors, false]]);
});

it('shows HQ what was tested, and what was not', function (): void {
    $this->artisan('platform:trial-save', ['file' => trialFile(['done_at' => now()->subDays(100)->toIso8601String()])]);
    $this->actingAs(staff())->get('/admin/trials')->assertInertia(fn ($page) => $page->component('scale/index')->has('kinds', 4)
        ->where('kinds.0.last.ok', true)->where('kinds.0.isOld', true)->where('kinds.2.last', null)->has('history', 1));
});
