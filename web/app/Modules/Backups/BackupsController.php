<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use App\Platform\Audit\Audit;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

final class BackupsController
{
    public function index(Settings $settings, Backups $backups, FileCopies $copies): Response
    {
        $last = $backups->lastGood();

        return Inertia::render('backups/index', [
            'keepDays' => $settings->get('backups.keep-days'),
            'places' => count(config('backups.disks')),
            'every' => $backups->every(),
            'loss' => $last === null ? null : (int) ceil($last->created_at->diffInMinutes(now())),
            'files' => ['on' => $copies->isOn(), 'at' => $copies->lastAt()?->toIso8601String()],
            // The last one of each day, so the line shows how the database grows.
            'sizes' => Backup::query()->toBase()->where('status', 'done')->where('created_at', '>=', now()->subDays(30))->selectRaw("distinct on (date_trunc('day', created_at)) created_at, size")->orderByRaw("date_trunc('day', created_at), created_at desc")->get()->map(fn (stdClass $one): array => ['at' => CarbonImmutable::parse($one->created_at)->toIso8601String(), 'size' => (int) $one->size]),
            'keyReady' => filled(config('backups.key')),
            'backups' => Backup::query()->latest('created_at')->limit(30)->get()->map(fn (Backup $backup): array => [
                'id' => $backup->id,
                'at' => $backup->created_at->toIso8601String(),
                'status' => $backup->status,
                'error' => $backup->error,
                'size' => $backup->size,
                'places' => count($backup->disks),
                'rows' => $backup->row_counts === null ? null : array_sum($backup->row_counts),
                'verifyOk' => $backup->verify_ok,
                'verifyMessage' => $backup->verify_message,
                'verifySeconds' => $backup->verify_seconds,
                'verifiedAt' => $backup->verified_at?->toIso8601String(),
            ]),
        ]);
    }

    public function store(Audit $audit): RedirectResponse
    {
        BackUpNow::dispatch();
        $audit->record('backup.started', 'database');

        return back()->with('message', 'The backup has started. It is checked as soon as it is ready.');
    }
}
