<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Platform\Audit\AuditEntry;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ActivityController
{
    public function __invoke(Request $request): Response
    {
        $search = trim((string) $request->string('search')->limit(80, ''));

        $entries = AuditEntry::query()
            ->with('user:id,name')
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($inner) => $inner
                    ->whereLike('action', $like)
                    ->orWhereLike('subject', $like)
                    ->orWhereLike('reason', $like));
            })
            ->latest('id')
            ->cursorPaginate(25)
            ->withQueryString();

        return Inertia::render('control/activity', [
            'search' => $search,
            'entries' => array_map(fn (AuditEntry $entry): array => [
                'id' => $entry->id,
                'at' => $entry->created_at->toIso8601String(),
                'who' => $entry->user->name ?? 'System',
                'action' => $entry->action,
                'subject' => $entry->subject,
                'before' => $entry->before,
                'after' => $entry->after,
                'reason' => $entry->reason,
            ], $entries->items()),
            'older' => $entries->nextPageUrl(),
            'newer' => $entries->previousPageUrl(),
        ]);
    }
}
