<?php

declare(strict_types=1);

namespace App\Modules\Social;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Goes out once. When we are not sure that it worked, we say so and never send it a second time by ourselves. */
final class SendPost implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 150;

    public function __construct(private readonly int $id) {}

    public function handle(Meta $meta, LinkedIn $linkedIn): void
    {
        $post = SocialPost::query()->with('account')->find($this->id);

        if ($post === null || $post->account === null || SocialPost::query()->whereKey($this->id)->where('state', 'waiting')->update(['state' => 'sending']) === 0) {
            return;
        }

        try {
            $address = ($post->place === 'linkedin' ? $linkedIn : $meta)->post($post->account, $post);
            $post->update(['state' => 'done', 'address' => $address, 'posted_at' => now()]);
        } catch (Refused $no) {
            $post->update(['state' => 'failed', 'why' => $no->getMessage()]);
            $no->isOver && $post->account->update(['broken_at' => now()]);
        } catch (Throwable $fault) {
            report($fault);
            $post->update(['state' => 'failed', 'why' => 'We lost the connection. Look at your account first: the post may be there.']);
        }
    }

    public function failed(): void
    {
        SocialPost::query()->whereKey($this->id)->where('state', 'sending')->update(['state' => 'failed', 'why' => 'This took too long. Look at your account first: the post may be there.']);
    }
}
