<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Modules\Ideas\Contracts\FaultDesk;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;

final readonly class Faults implements FaultDesk
{
    public function __construct(private Features $features, private Fixes $fixes) {}

    public function open(string $title, string $words, ?string $page, string $severity): ?int
    {
        if ($this->features->audience('module.ideas') === Audience::Off) {
            return null;
        }

        $score = Score::issue($severity, 1);

        return Idea::query()->create(['role' => 'monitor', 'kind' => 'fault', 'title' => mb_substr($title, 0, 120), 'words' => mb_substr($words, 0, 4000), 'page' => $page, 'stepped_at' => now(), 'severity' => $severity, 'score' => $score['score'], 'score_why' => $score['why'], 'level' => $severity])->id;
    }

    public function again(int $ideaId, string $why): void
    {
        $idea = Idea::query()->find($ideaId);

        // Pages that were open before the new version came may still say it for a while.
        if ($idea !== null && in_array($idea->step, [Step::Checking, Step::Live], true) && $idea->shipped_at?->lt(now()->subMinutes(Fixes::GRACE)) === true) {
            $this->fixes->reopen($idea, $why);
        }
    }
}
