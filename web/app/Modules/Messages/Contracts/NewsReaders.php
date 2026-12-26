<?php

declare(strict_types=1);

namespace App\Modules\Messages\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Members who said yes to emails with news. Nobody else gets a campaign from a member or from SRE. */
interface NewsReaders
{
    /**
     * @param  Builder<User>  $members
     * @return Builder<User> those of them who said yes
     */
    public function among(Builder $members): Builder;

    public function stop(int $userId): void;
}
