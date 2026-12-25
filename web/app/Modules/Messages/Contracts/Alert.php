<?php

declare(strict_types=1);

namespace App\Modules\Messages\Contracts;

/** One piece of news for one person. */
final readonly class Alert
{
    /**
     * @param  string  $key  the same news has the same key, and is told once
     * @param  string  $link  a path on this site
     * @param  Letter|null  $letter  the full email; without it, one is made from the title and words
     * @param  string|null  $text  the words for a phone; null when this news is never a text
     * @param  bool  $isEmailed  an email about this goes by itself, whatever they chose
     * @param  int  $wait  minutes before an email or text, for news that the person may be reading right now
     */
    public function __construct(public AlertKind $kind, public string $key, public string $title, public ?string $words, public string $link, public ?Letter $letter = null, public ?string $text = null, public int $wait = 0, public bool $isEmailed = false) {}
}
