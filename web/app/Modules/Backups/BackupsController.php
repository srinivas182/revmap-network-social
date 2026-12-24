<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use App\Platform\Audit\Audit;
use App\Platform\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class BackupsController
{
    public function index(Settings $settings): Response
    {
        return Inertia::render('backups/index', [
            'keepDays' => $settings->get('backups.keep-days'),
            'places' => count(config('backups.disks')),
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
