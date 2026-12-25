<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Answers\ProvidesAnswers;

/** "How do I make an offer?" */
final readonly class OfferAnswers implements ProvidesAnswers
{
    public function __construct(private OnPage $page) {}

    public function about(): string
    {
        return 'help';
    }

    public function look(string $question, Asker $asker): ?Found
    {
        if (! $this->page->isOpen($asker->user) || preg_match('/\b(make|making|put in|send|give|submit)\b.*\boffers?\b|\bhow\b.*\boffers?\b|\b(my|better|other) offers?\b/i', $question) !== 1) {
            return null;
        }

        return new Found('Open the page of the home and press Make an offer. You type your price, the deposit, when you want to settle and what must happen first, and you see the rules before you send it. You can make it better or take it back. An offer here is not a contract: nobody has to buy or sell until both have signed one. This is general information, not legal advice.', 70, steps: $asker->user === null ? [] : [['kind' => 'link', 'label' => 'My offers', 'href' => '/offers']]);
    }
}
