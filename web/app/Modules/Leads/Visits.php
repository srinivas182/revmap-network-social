<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Modules\Leads\Contracts\VisitLeads;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Platform\Events\EventRecorder;
use App\Platform\Features\Features;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Visits implements VisitLeads
{
    public function __construct(private readonly Features $features, private readonly OpenTimes $times, private readonly Score $score, private readonly EventRecorder $events) {}

    public function note(int $homeId, array $person, ?int $userId, string $kind, ?string $words, string $agreed, array $wants = [], bool $needsAnswer = false, ?int $by = null): ?int
    {
        $home = $this->times->home($homeId);

        if ($home === null || ! $this->features->enabled('leads.on') || ($person['email'] === null && $person['phone'] === null) || ($home->agencyId === null && $home->agentId === null)) {
            return null;
        }

        $board = $home->agencyId === null ? Board::ofPerson((int) $home->agentId, 'home') : Board::ofAgency($home->agencyId);

        return DB::transaction(function () use ($home, $board, $person, $userId, $kind, $words, $agreed, $wants, $needsAnswer, $by): int {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["leads.home.{$home->id}"]);
            $email = $person['email'] === null ? null : Str::lower($person['email']);
            $lead = Lead::query()->where(['board' => $board, 'kind' => 'home', 'subject_id' => $home->id])->whereNull('cleared_at')->where('created_at', '>', now()->subDays(90))
                ->where(fn ($any) => $any->when($email !== null, fn ($query) => $query->orWhere('email', $email))->when($person['phone'] !== null, fn ($query) => $query->orWhere('phone', $person['phone'])))->latest('id')->first();

            if ($lead === null) {
                $lead = Lead::query()->create([
                    'board' => $board, 'stage_id' => Board::stages($board)->firstOrFail()->id, 'kind' => 'home', 'subject_id' => $home->id, 'about' => mb_substr($home->fullAddress, 0, 200), 'agent_id' => $home->agentId, 'person_id' => $userId,
                    'name' => $person['name'], 'email' => $email, 'phone' => $person['phone'], 'wants' => $wants, 'agreed' => $agreed, 'moved_at' => now(), 'answered_at' => $needsAnswer ? null : now(),
                ]);
                $this->events->record(new LeadCame($lead->id, 'home', $home->id));
            } else {
                $lead->fill(['email' => $lead->email ?? $email, 'phone' => $lead->phone ?? $person['phone'], 'person_id' => $lead->person_id ?? $userId, 'wants' => array_values(array_unique([...$lead->wants, ...$wants]))]);
                $needsAnswer && $lead->ended_at === null && $lead->fill(['answered_at' => null, 'late_told_at' => null]);
                $lead->save();
            }

            $lead->note($kind, $words, $by);
            $lead->update($this->score->of($lead, DB::table('lead_events')->where('lead_id', $lead->id)->whereIn('kind', ['came', 'again'])->count()));

            return $lead->id;
        });
    }

    public function who(int $leadId): ?array
    {
        $lead = Lead::query()->whereNull('cleared_at')->find($leadId);

        return $lead === null ? null : ['name' => $lead->name, 'email' => $lead->email, 'phone' => $lead->phone, 'person' => $lead->person_id, 'agreed' => $lead->agreed];
    }
}
