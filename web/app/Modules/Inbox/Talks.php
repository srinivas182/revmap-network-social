<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\Inbox\Contracts\Question;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Talks implements Conversations
{
    public function __construct(private readonly Features $features, private readonly Post $post, private readonly HomeOwners $owners, private readonly Settings $settings, private readonly PrivateFiles $files) {}

    public function open(Question $question, bool $isOpening = true): ?int
    {
        if (! $this->features->enabled('inbox.on') || ($question->personId === null && $question->email === null) || $question->agentId === null) {
            return null;
        }

        $thread = Thread::query()->where('lead_id', $question->leadId)->first() ?? Thread::query()->create([
            'kind' => 'chat', 'topic' => $question->topic, 'subject_id' => $question->subjectId, 'about' => $question->about, 'lead_id' => $question->leadId, 'agency_id' => $question->agencyId,
            'name' => $question->name, 'guest_email' => $question->personId === null ? $question->email : null, 'last_at' => now(),
        ]);
        $question->personId === null || $thread->join($question->personId, Side::Asker);
        // The person who writes this is only sometimes the agent of the home, such as the owner of the agency.
        $question->agentId === $question->personId || $thread->join($question->agentId, Side::Agent);

        foreach ($question->topic === 'home' && $question->subjectId !== null ? $this->owners->readers($question->subjectId) : [] as $owner) {
            in_array($owner, [$question->agentId, $question->personId], true) || $thread->join($owner, Side::Owner);
        }

        if ($isOpening && $question->words !== null) {
            $by = $question->personId === null ? null : User::query()->whereKey($question->personId)->first();
            $this->post->write($thread, Side::Asker, $by, $question->words, 'ask.'.Str::random(12), isTold: true);
        }

        return $thread->id;
    }

    public function answer(int $threadId, User $by, string $words): void
    {
        $thread = Thread::query()->whereKey($threadId)->firstOrFail();
        $thread->join($by->id, Side::Agent);
        $this->post->write($thread, Side::Agent, $by, $words, 'answer.'.Str::random(12));
    }

    public function auto(int $threadId, User $by, string $words): bool
    {
        $thread = Thread::query()->find($threadId);

        if ($thread === null || $this->asker($threadId, $by->id) === null || $thread->closed_at !== null || $thread->waits_since === null) {
            return false;
        }

        // Their own answer, or an automatic one of today, is enough.
        $since = $thread->waits_since->max(now()->subDay());

        if ($thread->messages()->where('side', Side::Agent->value)->where(fn ($some) => $some->where('created_at', '>=', $since)->orWhere(fn ($auto) => $auto->where('is_auto', true)->where('created_at', '>=', now()->subDay())))->exists()) {
            return false;
        }

        $this->post->write($thread, Side::Agent, $by, $words, "auto.{$thread->last_id}", isAuto: true);

        return true;
    }

    public function asker(int $threadId, int $userId): ?array
    {
        $thread = Thread::query()->find($threadId);

        return $thread === null || $thread->isSupport() || ($thread->people()[$userId]['side'] ?? null) !== Side::Agent->value ? null : ['first' => Str::before($thread->name, ' '), 'home' => $thread->about];
    }

    public function hand(int $leadId, int $agentId): void
    {
        $thread = Thread::query()->where('lead_id', $leadId)->first();

        if ($thread !== null) {
            DB::table('thread_people')->where(['thread_id' => $thread->id, 'side' => Side::Agent->value])->where('user_id', '!=', $agentId)->delete();
            $thread->join($agentId, Side::Agent);
        }
    }

    public function closeTo(int $homeId, ?int $ownerId = null): void
    {
        DB::table('thread_people')->where('side', Side::Owner->value)->when($ownerId !== null, fn ($query) => $query->where('user_id', $ownerId))->whereIn('thread_id', Thread::query()->where(['topic' => 'home', 'subject_id' => $homeId])->select('id'))->delete();
    }

    public function ofLead(int $leadId): ?int
    {
        return Thread::query()->where('lead_id', $leadId)->value('id');
    }

    public function between(User $from, User $to, string $words): ?int
    {
        if ($from->id === $to->id || ! $this->features->enabled('inbox.on') || $to->suspended_at !== null || $this->areApart($from->id, $to->id) || DB::table('thread_stops')->where('user_id', $from->id)->exists()) {
            return null;
        }

        // Two presses at the same moment make one conversation.
        return DB::transaction(function () use ($from, $to, $words): ?int {
            DB::select('select pg_advisory_xact_lock(?, ?)', [min($from->id, $to->id), max($from->id, $to->id)]);
            $known = $this->with($from->id, [$to->id])[$to->id] ?? null;

            if ($known !== null) {
                return $known;
            }

            if ($this->whyNot($from, $to) !== null) {
                return null;
            }

            $thread = Thread::query()->create(['kind' => 'chat', 'topic' => Thread::PERSON, 'about' => 'Your network', 'name' => $from->name, 'last_at' => now()]);
            $thread->join($from->id, Side::Asker);
            $thread->join($to->id, Side::Agent);
            $this->post->write($thread, Side::Asker, $from, $words, 'hello.'.Str::random(12));

            return $thread->id;
        });
    }

    public function room(int $tripId, string $about, User $guest, User $owner, string $words, CarbonImmutable $ends): ?int
    {
        if (! $this->features->enabled('inbox.on')) {
            return null;
        }

        $thread = Thread::query()->where(['topic' => Thread::STAY, 'subject_id' => $tripId])->first();

        if ($thread === null) {
            $thread = Thread::query()->create(['kind' => 'chat', 'topic' => Thread::STAY, 'subject_id' => $tripId, 'about' => Str::limit($about, 190, ''), 'name' => $guest->name, 'last_at' => now()]);
            $thread->join($guest->id, Side::Asker);
            $thread->join($owner->id, Side::Agent);
            $this->post->write($thread, Side::Agent, $owner, $words, "stay.{$tripId}", isTold: true);
            // After the first words, so an owner who says yes late still makes a chat that can be read.
            $thread->update(['ends_at' => $ends]);
        }

        return $thread->id;
    }

    public function say(int $threadId, User $who, string $words, array $files): void
    {
        $thread = Thread::query()->where('topic', Thread::STAY)->findOrFail($threadId);
        $side = DB::table('thread_people')->where(['thread_id' => $threadId, 'user_id' => $who->id])->value('side');
        $thread->hasEnded() || ! is_string($side) || $this->post->write($thread, Side::from($side), $who, $words, 'say.'.Str::random(12), $this->files->read($files), isTold: true);
    }

    public function endRoom(int $threadId, CarbonImmutable $ends): void
    {
        Thread::query()->where('topic', Thread::STAY)->whereKey($threadId)->update(['ends_at' => $ends]);
    }

    /** Why a first message cannot go. It never says who blocked whom. */
    public function whyNot(User $from, User $to): ?string
    {
        if ($from->id === $to->id || ! $this->features->enabled('inbox.on') || $to->suspended_at !== null || $to->closes_at !== null || $this->areApart($from->id, $to->id)) {
            return 'You cannot write to this person now.';
        }

        if (! $this->mayWrite($from->id)) {
            return 'You cannot write to others now. Ask SRE Support why.';
        }

        if (isset($this->with($from->id, [$to->id])[$to->id])) {
            return null;
        }

        if (DB::table('chat_closed')->where('user_id', $to->id)->exists()) {
            return 'This person does not take new messages.';
        }

        $most = (int) $this->settings->get('inbox.new-people');
        $today = DB::table('threads')->join('thread_people as me', 'me.thread_id', '=', 'threads.id')->where(['topic' => Thread::PERSON, 'me.user_id' => $from->id, 'me.side' => Side::Asker->value])->where('threads.created_at', '>=', now()->subDay())->count();

        return $today >= $most ? "You wrote to {$most} new people today. You can write to more tomorrow." : null;
    }

    public function with(int $userId, array $others): array
    {
        return DB::table('threads')->join('thread_people as me', 'me.thread_id', '=', 'threads.id')->join('thread_people as them', 'them.thread_id', '=', 'threads.id')
            ->where(['topic' => Thread::PERSON, 'me.user_id' => $userId])->whereIn('them.user_id', $others)->where('them.user_id', '<>', $userId)->orderBy('threads.id')->pluck('threads.id', 'them.user_id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    public function unread(int $userId): int
    {
        return DB::table('thread_people as me')->join('threads', 'threads.id', '=', 'me.thread_id')->where('me.user_id', $userId)->whereNull('threads.closed_at')->whereColumn('threads.last_id', '>', 'me.read_to')->whereColumn('threads.last_side', '!=', 'me.side')->count();
    }

    /** The part of them that somebody asked about a home, an agent or an advert of this person, or that this person asked. */
    public function unreadAsked(int $userId, Side $side = Side::Agent): int
    {
        return DB::table('thread_people as me')->join('threads', 'threads.id', '=', 'me.thread_id')->where('me.user_id', $userId)->whereNull('threads.closed_at')->whereColumn('threads.last_id', '>', 'me.read_to')->whereColumn('threads.last_side', '!=', 'me.side')->where('threads.kind', 'chat')->whereNotIn('threads.topic', [Thread::PERSON, Thread::STAY])->where('me.side', $side->value)->count();
    }

    public function mayWrite(int $userId): bool
    {
        return DB::table('thread_stops')->where('user_id', $userId)->doesntExist();
    }

    public function stop(int $userId): void
    {
        DB::table('thread_stops')->insertOrIgnore(['user_id' => $userId, 'created_at' => now()]);
    }

    public function areApart(?int $person, ?int $other): bool
    {
        return $person !== null && $other !== null && DB::table('thread_blocks')->where(fn ($pair) => $pair->where(['user_id' => $person, 'blocked_id' => $other]))->orWhere(fn ($pair) => $pair->where(['user_id' => $other, 'blocked_id' => $person]))->exists();
    }
}
