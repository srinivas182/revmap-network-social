<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use App\Modules\Access\Contracts\AccountGuard;
use App\Platform\Features\Features;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Alerts on a phone, through Expo to Apple and Google. They read what passes, so an
 * alert says that something came and from whom, and never what someone wrote.
 */
final readonly class Push
{
    public function __construct(private Features $features, private AccountGuard $guard) {}

    public function reaches(User $user): bool
    {
        return $this->features->enabled('messages.push', $user) && DB::table('push_lines')->where('user_id', $user->id)->exists();
    }

    /** @return list<string> phones of this person that are still signed in */
    public function lines(int $user): array
    {
        $lines = DB::table('push_lines')->where('user_id', $user)->pluck('token', 'device_id');

        return array_values($lines->only($this->guard->live(array_values(array_map(strval(...), $lines->keys()->all()))))->all());
    }

    public function send(int $user, string $title, string $link, ?string $kind = null): void
    {
        SendPush::dispatch($user, Str::limit($title, 120), $link, $kind)->afterCommit();
    }
}
