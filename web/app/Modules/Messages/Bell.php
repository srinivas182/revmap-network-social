<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use Illuminate\Support\Facades\DB;

final readonly class Bell
{
    public function __construct(private Conversations $talks) {}

    /** @return array{alerts: int, chats: int} */
    public function numbers(User $user): array
    {
        // A question about a home is a conversation too, so the menu counts it as well.
        return ['alerts' => DB::table('alerts')->where('user_id', $user->id)->whereNull('read_at')->count(), 'chats' => $this->talks->unread($user->id)];
    }
}
