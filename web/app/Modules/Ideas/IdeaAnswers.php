<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Answers\ProvidesAnswers;
use App\Platform\Features\Features;
use Illuminate\Support\Str;

/** "I found a bug" and "I have an idea" go to the right place from the assistant. */
final readonly class IdeaAnswers implements ProvidesAnswers
{
    public function __construct(private Features $features) {}

    public function about(): string
    {
        return 'help';
    }

    public function look(string $question, Asker $asker): ?Found
    {
        $text = Str::lower($question);

        if ($asker->user === null || ! $this->features->enabled('module.ideas', $asker->user) || preg_match('/\b(i have an idea|an idea for (you|sre)|suggest(ion)? (for|to) (you|sre)|make a suggestion|(found|report|there is) (a |an )?(bug|error|fault|issue|mistake)|feature request|recognition wall)\b/', $text) !== 1) {
            return null;
        }

        return new Found('Please tell us. A person at SRE reads every one, and you see each step. When it goes live, we thank you.', 70, steps: [['kind' => 'link', 'label' => 'Tell us', 'href' => '/ideas']]);
    }
}
