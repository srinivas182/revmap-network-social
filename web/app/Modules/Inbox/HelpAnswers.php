<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Platform\Answers\Asker;
use App\Platform\Answers\Best;
use App\Platform\Answers\Fact;
use App\Platform\Answers\Found;
use App\Platform\Answers\ProvidesAnswers;
use App\Platform\Features\Features;

/** Help pages that SRE wrote and made public. */
final readonly class HelpAnswers implements ProvidesAnswers
{
    public function __construct(private Features $features) {}

    public function about(): string
    {
        return 'help';
    }

    public function look(string $question, Asker $asker): ?Found
    {
        if (! $this->features->enabled('support.on', $asker->user)) {
            return null;
        }

        $facts = HelpArticle::matching($question, 8)->map(fn (HelpArticle $one): Fact => new Fact($one->title, HelpArticle::plain($one->body), "/help/{$one->slug}"))->all();
        $best = Best::of($question, array_values($facts), 2);

        return $best === [] ? null : new Found(facts: $best);
    }
}
