<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\Leads\Contracts\CallLeads;
use Carbon\CarbonImmutable;

final class Calls implements CallLeads
{
    public function __construct(private readonly Intake $intake, private readonly Conversations $talks) {}

    public function to(string $kind, int $id): ?array
    {
        $target = $this->target($kind, $id);

        // Someone who sells their own home answers in writing. A call comes only when they choose to ring.
        return $target === null || $target->tell === null || $target->to === 'the owner of this home' ? null : ['to' => $target->to, 'agreement' => $target->agreement(), 'agent' => $target->tell, 'agency' => $target->agency(), 'about' => $target->about];
    }

    public function take(string $kind, int $id, array $person, ?User $user, string $about, string $words, CarbonImmutable $at): ?int
    {
        $target = $this->target($kind, $id, $about);

        if ($target === null || $this->talks->areApart($user?->id, $target->tell)) {
            return null;
        }

        $lead = $this->intake->take($target, [...$person, 'message' => $words, 'wants' => ['call']], $user);
        // A few minutes before, the agent hears who to ring.
        $lead->update(['remind_at' => $at->subMinutes(10), 'remind_of' => mb_substr("Call {$lead->name}: {$lead->phone}", 0, 120), 'reminded_at' => null]);

        return $lead->id;
    }

    public function off(int $leadId, string $words): void
    {
        $lead = Lead::query()->find($leadId);
        $lead?->note('cancelled', $words, null);
        $lead?->update(['remind_at' => null, 'remind_of' => null]);
    }

    public function ends(array $leads): array
    {
        return Lead::query()->with('stage')->whereKey($leads)->get()->mapWithKeys(fn (Lead $one): array => [$one->id => $one->stage->kind])->all();
    }

    private function target(string $kind, int $id, ?string $about = null): ?Target
    {
        return in_array($kind, ['home', 'agent'], true) ? Target::find($kind, $id)?->forCall($about) : null;
    }
}
