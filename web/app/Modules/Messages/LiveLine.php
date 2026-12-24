<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Modules\Messages\Contracts\Live;
use Illuminate\Support\Facades\DB;

final class LiveLine implements Live
{
    public function nudge(array $users, string $what): void
    {
        if (! self::isOn()) {
            return;
        }

        // The message is saved already. A quiet line only means the page looks again a few seconds later.
        DB::afterCommit(function () use ($users, $what): void {
            foreach (array_unique($users) as $user) {
                rescue(fn () => event(new Nudge($user, $what)));
            }
        });
    }

    public static function isOn(): bool
    {
        return config('broadcasting.default') === 'reverb' && filled(config('broadcasting.connections.reverb.key'));
    }

    /** @return array{key: string, port: int|null}|null what a page needs to listen */
    public static function door(): ?array
    {
        return self::isOn() ? ['key' => (string) config('broadcasting.connections.reverb.key'), 'port' => config('broadcasting.public_port') === null ? null : (int) config('broadcasting.public_port')] : null;
    }
}
