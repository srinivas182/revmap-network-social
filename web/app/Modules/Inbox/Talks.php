<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\Inbox\Contracts\Question;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Platform\Features\Features;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Talks implements Conversations
{
    public function __construct(private readonly Features $features, private readonly Post $post, private readonly HomeOwners $owners) {}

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

    public function areApart(?int $person, ?int $other): bool
    {
        return $person !== null && $other !== null && DB::table('thread_blocks')->where(fn ($pair) => $pair->where(['user_id' => $person, 'blocked_id' => $other]))->orWhere(fn ($pair) => $pair->where(['user_id' => $other, 'blocked_id' => $person]))->exists();
    }
}
