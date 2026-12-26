<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Contracts;

/** A task that another module gives to somebody. */
final readonly class NewTask
{
    /**
     * @param  int|null  $by  who gives it; null when a workflow does
     * @param  string|null  $key  the same key never makes a second task
     * @param  string|null  $dueOn  a day such as 2027-01-31
     * @param  string|null  $link  a page on this site
     * @param  list<string>  $steps
     */
    public function __construct(public int $for, public string $title, public ?int $by = null, public ?int $agencyId = null, public ?string $details = null, public ?string $about = null, public ?string $link = null, public ?string $dueOn = null, public bool $isUrgent = false, public array $steps = [], public ?string $key = null, public string $kind = 'own') {}
}
