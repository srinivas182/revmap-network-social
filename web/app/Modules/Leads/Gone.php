<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Modules\Leads\Contracts\LostInterest;

final readonly class Gone implements LostInterest
{
    public function __construct(private LeadWork $work) {}

    public function gone(int $homeId, User $person, string $words): ?int
    {
        $lead = Lead::query()->with('stage')->where(['kind' => 'home', 'subject_id' => $homeId])->whereNull('cleared_at')->where(fn ($any) => $any->where('person_id', $person->id)->orWhere('email', $person->email))->latest('id')->first();

        if ($lead === null) {
            return null;
        }

        $lead->note('note', $words, $person->id);
        $stage = $lead->stages()->firstWhere('kind', 'lost');
        // Someone who bought it stays the buyer, also without the folder.
        $lead->stage->kind === 'open' && $stage !== null && $this->work->move($lead, $stage, $person, why: 'Not interested');

        return $lead->id;
    }
}
