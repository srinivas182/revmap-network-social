<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Features\Features;
use App\Platform\Skills\Done;
use App\Platform\Skills\NotClear;
use App\Platform\Skills\ProvidesSkills;
use App\Platform\Skills\Skill;
use App\Platform\Skills\Wish;
use Illuminate\Database\Eloquent\Builder;

/** "Which messages wait for me?" The words of a message stay in the inbox. */
final readonly class InboxSkills implements ProvidesSkills
{
    public function __construct(private Door $door, private Features $features) {}

    public function skills(Asker $asker): array
    {
        return $asker->user !== null && $this->features->enabled('inbox.on', $asker->user) ? [new Skill('messages.look', 'Show messages that are new or wait for an answer. "Do I have messages?"', [], false)] : [];
    }

    public function hear(string $words, Asker $asker): ?Wish
    {
        return $this->skills($asker) !== [] && preg_match('/\b(what|which|any|show|new|unread|do i have|my|how many)\b.*\b(messages|chats|inbox)\b/i', $words) === 1 && preg_match('/\b(how (do|can|to)|send|write|workflow|task)\b/i', $words) === 0 ? new Wish('messages.look') : null;
    }

    public function look(string $skill, array $said, Asker $asker): Found
    {
        $user = $asker->user ?? throw new NotClear('Please sign in first.');
        $threads = $this->door->threads($user)->leftJoin('thread_people as me', fn ($join) => $join->on('me.thread_id', '=', 'threads.id')->where('me.user_id', $user->id))->whereNull('closed_at')
            ->where(fn (Builder $any) => $any->where(fn (Builder $new) => $new->whereNotNull('me.side')->whereColumn('threads.last_id', '>', 'me.read_to')->whereColumn('threads.last_side', '!=', 'me.side'))
                ->orWhere(fn (Builder $waits) => $waits->whereNotNull('waits_since')->where('kind', 'chat')->where(fn (Builder $one) => $one->whereNull('me.side')->orWhere('me.side', 'agent'))));
        $total = (clone $threads)->count('threads.id');
        $some = $threads->orderByDesc('last_at')->limit(6)->get(['threads.*', 'me.side as my_side']);

        return new Found($total === 0 ? 'No messages wait for you.' : ($total === 1 ? '1 message waits' : "{$total} messages wait").' for you.', 90,
            items: array_values($some->map(fn (Thread $one): array => ['title' => $one->isSupport() ? 'SRE Support' : (($one->getAttribute('my_side') ?? 'agent') === 'agent' ? $one->name : 'An answer for you'), 'detail' => (string) $one->about, 'action' => 'Open', 'href' => "/messages/{$one->id}"])->all()),
            steps: [['kind' => 'link', 'label' => 'Open messages', 'href' => '/messages']]);
    }

    public function plan(string $skill, array $said, Asker $asker): array
    {
        throw new NotClear('I can only show this.');
    }

    public function do(string $skill, array $exact, Asker $asker): Done
    {
        throw new NotClear('I can only show this.');
    }
}
