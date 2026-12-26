<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Contracts;

/** Lets another module, such as a workflow, give somebody a task. */
interface TaskBook
{
    /** @return int|null the task, or null while tasks are off */
    public function give(NewTask $task): ?int;
}
