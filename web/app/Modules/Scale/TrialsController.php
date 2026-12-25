<?php

declare(strict_types=1);

namespace App\Modules\Scale;

use Inertia\Inertia;
use Inertia\Response;

final class TrialsController
{
    /** Drills are done again after this many days. */
    private const DAYS = 90;

    public function __invoke(): Response
    {
        $all = Trial::query()->latest('done_at')->latest('id')->limit(60)->get();

        return Inertia::render('scale/index', [
            'kinds' => array_map(function (Kind $kind) use ($all): array {
                $last = $all->firstWhere('kind', $kind);

                return ['key' => $kind->value, 'label' => $kind->label(), 'last' => $last === null ? null : $this->line($last), 'isOld' => $last !== null && $last->done_at->lt(now()->subDays(self::DAYS))];
            }, Kind::cases()),
            'history' => $all->map(fn (Trial $one): array => ['id' => $one->id, 'label' => $one->kind->label(), 'place' => $one->place, 'homes' => $one->homes, 'people' => $one->people, 'ok' => $one->ok, 'at' => $one->done_at->toIso8601String(), 'slow' => count(array_filter($one->results, fn (array $result): bool => ! $result['ok']))])->values(),
        ]);
    }

    /** @return array<string, mixed> */
    private function line(Trial $one): array
    {
        return ['place' => $one->place, 'homes' => $one->homes, 'people' => $one->people, 'ok' => $one->ok, 'at' => $one->done_at->toIso8601String(), 'results' => $one->results];
    }
}
