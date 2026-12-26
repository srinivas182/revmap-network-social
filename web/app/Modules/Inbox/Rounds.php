<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\People\Contracts\Signatures;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Every minute: the answers for people without an account go out, a few messages in one email. */
final class Rounds extends Command
{
    protected $signature = 'inbox:rounds';

    protected $description = 'Email answers to people without an account';

    public function handle(Messenger $messenger, Signatures $signatures): int
    {
        if (! $messenger->canEmail()) {
            return self::SUCCESS;
        }

        foreach (Thread::query()->whereNotNull('guest_email')->where('guest_due_at', '<=', now())->limit(500)->get() as $thread) {
            // Two servers may do this at the same minute.
            if (Thread::query()->whereKey($thread->id)->where('guest_due_at', $thread->guest_due_at)->update(['guest_due_at' => null]) !== 1) {
                continue;
            }

            $new = $thread->messages()->with(['files', 'user:id,name'])->where('id', '>', $thread->guest_sent_to)->whereIn('side', ['agent', 'support'])->whereNull('removed_at')->orderBy('id')->limit(20)->get();
            $last = $new->last();

            if ($last === null) {
                continue;
            }

            $lines = [];

            foreach ($new as $one) {
                $lines = [...$lines, ...array_filter(array_map(trim(...), preg_split('/\R\s*\R/', (string) $one->words) ?: [])), ...$one->files->map(fn (MessageFile $file): string => "Attached: {$file->name}. Open it on the page below.")->all()];
            }

            $who = $thread->isSupport() ? 'SRE Support' : ($last->user->name ?? 'The agent');
            $address = Inbound::address($thread);
            $messenger->email((string) $thread->guest_email, new Letter("{$who} answered: {$thread->about}", "{$who} answered you", Str::before($thread->name, ' '), $lines, button: 'Answer', link: $thread->guestLink(), note: ($address === null ? 'Press the button to answer.' : 'Press the button, or just reply to this email.').' The page is private: only people with this email can open it.', replyTo: $address ?? ($thread->isSupport() ? null : $last->user?->email), signature: $thread->isSupport() || $last->user === null ? null : $signatures->of($last->user->id), key: 'inbox.answer'));
            $thread->update(['guest_sent_to' => $last->id]);
        }

        return self::SUCCESS;
    }
}
