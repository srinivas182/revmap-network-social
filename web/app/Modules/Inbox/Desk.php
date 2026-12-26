<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use App\Modules\Inbox\Contracts\HelpDesk;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Settings\Settings;
use Illuminate\Support\Str;

final class Desk implements HelpDesk
{
    public function __construct(private readonly Post $post, private readonly Messenger $messenger, private readonly Settings $settings) {}

    public function open(?User $user, string $name, ?string $email, string $topic, string $title, string $words): int
    {
        return $this->start($user, $name, $email, Topic::from($topic), $title, $words)->id;
    }

    /** @param list<array{bytes: string, name: string, mime: string}> $files */
    public function start(?User $user, string $name, ?string $email, Topic $topic, string $title, string $words, array $files = []): Thread
    {
        $thread = Thread::query()->create(['kind' => 'support', 'topic' => $topic->value, 'about' => $title, 'name' => $user->name ?? $name, 'guest_email' => $user === null && $email !== null ? Str::lower($email) : null, 'last_at' => now()]);
        $user === null || $thread->join($user->id, Side::Asker);
        $this->post->write($thread, Side::Asker, $user, $words, 'ask.'.Str::random(12), $files);
        $desk = $this->settings->get('messages.support-email');
        is_string($desk) && $this->messenger->canEmail() && $this->messenger->email($desk, new Letter("Help request {$thread->id}: {$thread->about}", $thread->about, 'team', ["{$thread->name} asks about: {$topic->label()}.", ...($topic->isUrgent() ? ['This is about safety, so please look now.'] : [])], button: 'Open it', link: url("/admin/support/{$thread->id}"), key: 'inbox.help'));

        return $thread;
    }

    public function add(int $id, string $words): void
    {
        $thread = Thread::query()->where('kind', 'support')->whereKey($id)->first();
        $thread === null || $this->post->write($thread, Side::Event, null, $words, 'event.'.Str::random(12));
    }
}
