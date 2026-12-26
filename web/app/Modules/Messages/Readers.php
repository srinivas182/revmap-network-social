<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\NewsReaders;
use Illuminate\Database\Eloquent\Builder;

final class Readers implements NewsReaders
{
    public function among(Builder $members): Builder
    {
        return $members->whereNull('users.suspended_at')->whereNull('users.closes_at')->whereIn('users.id', Choices::query()->select('user_id')->whereRaw("coalesce(email->>'".AlertKind::News->value."', 'false') = 'true'"));
    }

    public function stop(int $userId): void
    {
        $choices = Choices::of($userId);
        $choices->email = [...$choices->email, AlertKind::News->value => false];
        $choices->save();
    }
}
