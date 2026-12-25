<?php

declare(strict_types=1);

namespace App\Platform\Helper;

/** An answer that is ready without AI, and what AI may use to put it into better words. */
final readonly class Made
{
    /**
     * @param  string  $text  our own words, right without any AI
     * @param  string|null  $rules  how AI writes it, or null when our own words are enough
     * @param  string  $facts  the only facts AI may use; empty means the text itself
     * @param  array<string, string>  $names  a mark such as "Agent 1" => the name that never goes to AI
     * @param  list<string>  $never  patterns that throw an AI answer away
     * @param  bool  $isLetter  words to copy and send, so the person can change them
     * @param  list<array{label: string, href: string}>  $links
     */
    public function __construct(public string $text, public ?string $rules = null, public string $facts = '', public int $words = 120, public array $names = [], public array $never = [], public bool $isLetter = false, public array $links = []) {}

    /** No AI answer that promises money, or says what a home is worth, ever reaches a person. */
    public function isGood(string $answer): bool
    {
        foreach ([...self::NEVER, ...$this->never] as $pattern) {
            if (preg_match($pattern, $answer) === 1) {
                return false;
            }
        }

        return true;
    }

    private const NEVER = ['/\b(guarantee[ds]?|promise[ds]?)\b/i', '/\b(is|are|be)\s+(easily\s+|probably\s+)?worth\s+\$?\d/i', '/https?:|www\./i'];

    /** For words about rewards. */
    public const NO_EARNINGS = ['/\byou(?:\'ll| will| can| could| would| should| may| might)\s+(?:\w+\s+){0,3}(?:earn|make|get|receive|win)\b/i', '/\b(earn|make)\s+(more|extra|easy|good|up to)\b/i', '/\b(income|profit|rich)\b/i'];
}
