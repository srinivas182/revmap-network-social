<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Modules\Messages\Contracts\AlertKind;
use App\Platform\Roles\StaffArea;

/** One thing that can start a workflow. */
final readonly class Trigger
{
    /**
     * @param  AlertKind|null  $kind  news of this kind; null for a clock or an event of the platform
     * @param  string|null  $key  a pattern for the key of the news
     * @param  string|null  $title  a pattern for its title
     * @param  bool  $forTeam  the owner of an agency may choose it for everyone in the team
     * @param  bool  $canAnswer  there is a conversation, so an answer can go out by itself
     * @param  StaffArea|null  $area  an event of the platform, for people at SRE who may open this part
     */
    public function __construct(public string $id, public string $group, public string $label, public ?AlertKind $kind = null, public ?string $key = null, public ?string $title = null, public bool $forTeam = false, public bool $canAnswer = false, public ?StaffArea $area = null, public bool $isClock = false) {}

    public function fits(string $kind, string $key, string $title): bool
    {
        return $this->kind?->value === $kind && ($this->key === null || preg_match("~{$this->key}~", $key) === 1) && ($this->title === null || preg_match("~{$this->title}~i", $title) === 1);
    }
}
