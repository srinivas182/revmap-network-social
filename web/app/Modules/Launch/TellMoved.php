<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Tells everyone who came from the old website how to sign in. Once each, also when it stops halfway. */
final class TellMoved implements ShouldQueue
{
    use Queueable;

    private const AT_ONCE = 50;

    public function handle(Messenger $messenger): void
    {
        if (! $messenger->canEmail()) {
            return;
        }

        $rows = DB::table('moved')->where('kind', 'person')->whereNull('told_at')->orderBy('id')->limit(self::AT_ONCE)->get(['id', 'new_id']);
        $people = User::query()->whereIn('id', $rows->pluck('new_id'))->whereNull('suspended_at')->get()->keyBy('id');

        foreach ($rows as $row) {
            // Marked first: one email too few is better than two.
            if (DB::table('moved')->where('id', $row->id)->whereNull('told_at')->update(['told_at' => now()]) === 1 && ($user = $people->get((int) $row->new_id)) !== null) {
                $messenger->email($user->email, new Letter('Your account at the new Social Real Estate', 'We have moved to a new website', $user->firstName(), [
                    'Your account came with us. Your old password did not, to keep you safe.', 'Sign in with this email address. We send you a code, and that is all.', 'Homes from the old website wait as drafts, so you can look at them first.',
                ], button: 'Sign in', link: url('/login'), note: 'We never ask for your password or your card by email.', key: 'launch.moved'));
            }
        }

        $rows->count() === self::AT_ONCE && self::dispatch()->delay(now()->addMinute());
    }
}
