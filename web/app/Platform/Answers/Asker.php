<?php

declare(strict_types=1);

namespace App\Platform\Answers;

use App\Models\User;
use App\Platform\Roles\RoleContext;

/** Who asks, and from where. Every answer is made with what this person may see, and nothing else. */
final readonly class Asker
{
    /**
     * @param  int|null  $home  the home on their screen
     * @param  string  $before  their question before this one
     * @param  array<string, mixed>  $search  the filters of the search before this one
     * @param  int|null  $page  the agent whose page they are on
     */
    public function __construct(public ?User $user = null, public ?RoleContext $role = null, public ?int $home = null, public string $before = '', public array $search = [], public ?int $page = null) {}
}
