<?php

declare(strict_types=1);

namespace App\Modules\Campaigns;

/** One ready email. The words are the same for everyone; only the name, the look and one line of their own differ. */
final readonly class Campaign
{
    /**
     * @param  list<string>  $lines  with marks such as {home}, {suburb} and {agency}
     * @param  bool  $isFirst  about something they just did, so it goes also when another one went today
     */
    public function __construct(public string $key, public string $group, public string $icon, public string $name, public string $when, public string $who, public string $subject, public string $title, public array $lines, public ?string $button = null, public bool $isFirst = false) {}
}
