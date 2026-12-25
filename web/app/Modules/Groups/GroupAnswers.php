<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Answers\ProvidesAnswers;
use App\Platform\Features\Features;
use Illuminate\Support\Str;

/** "Can my club raise money here?" */
final readonly class GroupAnswers implements ProvidesAnswers
{
    public function __construct(private Features $features) {}

    public function about(): string
    {
        return 'help';
    }

    public function look(string $question, Asker $asker): ?Found
    {
        if (! $this->features->enabled('module.groups', $asker->user) || preg_match('/\b(club|school|charity|community group|not.for.profit|fund ?rais\w*|raise money)\b.*\b(raise|money|join|help|how|earn|support|fund\w*|here)\b|\b(raise|fund ?rais\w*)\b.*\b(club|school|charity|group|money)\b/', Str::lower($question)) !== 1 || preg_match('/\bnear|zone|catchment\b/', Str::lower($question)) === 1) {
            return null;
        }

        return new Found('Yes. A club, school or charity can join for free. A person at SRE checks it first. Then members share homes for the group, and when that leads to a result, a part of what SRE earns goes to the group. Two managers must agree before money moves, and it can only go to the bank account of the group. We cannot say how much it will be.', 70, steps: [['kind' => 'link', 'label' => 'See the groups', 'href' => '/groups'], ['kind' => 'link', 'label' => 'How it works', 'href' => '/for/community']]);
    }
}
