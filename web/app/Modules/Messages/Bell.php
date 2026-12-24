<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class Bell
{
    /** @return array{alerts: int, chats: int} */
    public function numbers(User $user): array
    {
        $row = DB::table('alerts')->where('user_id', $user->id)->whereNull('read_at')->selectRaw("count(*) as alerts, count(*) filter (where kind = 'chat') as chats")->firstOrFail();

        return ['alerts' => (int) $row->alerts, 'chats' => (int) $row->chats];
    }
}
