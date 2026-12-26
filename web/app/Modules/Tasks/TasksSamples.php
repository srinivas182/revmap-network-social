<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Models\User;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Illuminate\Support\Facades\DB;

/** Tasks for each role, so a tester sees late ones, today's, a question and a list with steps. */
final class TasksSamples implements AddsSamples, ProvidesSamples
{
    /** For whom, who gave it, the kind, the title, days from today, a time, urgent, repeats, steps */
    private const JOBS = [
        ['agent', 'agency', 'team', 'Send the seller report for 3 Sample Street', -1, null, true, null, []], ['agent', 'agency', 'team', 'Call the people who visited on Saturday', 0, '15:00', false, null, []], ['agent', 'agent', 'own', 'Prepare the open home', 1, null, false, null, ['Print the QR code for the door', 'Put out the signs', 'Tell the seller how it went']], ['agent', 'agent', 'own', 'Look at my late leads', 0, '09:00', false, 'day', []],
        ['agent2', 'agency', 'team', 'Order new photos for 7 Test Avenue', -4, null, false, null, []], ['agent2', 'agency', 'team', 'Check the contract dates', -2, null, false, null, []], ['agent2', 'agency', 'team', 'Write the listing for the new home', 2, null, false, null, []], ['staff', 'agency', 'team', 'Update the window display', 3, null, false, 'week', []], ['manager', 'agency', 'team', 'Check smoke alarms in Lara', 5, null, false, null, []],
        ['agency', 'agency', 'own', 'Plan the team meeting', 0, '16:30', false, 'week', []], ['agency', 'agency', 'own', 'Look at the prices of next month', 6, null, false, null, []], ['seller', 'agent', 'client', 'Send me the council rates notice', 1, null, false, null, []], ['seller', 'seller', 'own', 'Get my home ready', 8, null, false, null, ['Fix what is small and broken', 'Clear every room', 'Tidy the garden and the front door']],
        ['buyer', 'agent', 'client', 'Tell me which open home suits you', 0, null, false, null, []], ['buyer', 'buyer', 'own', 'Talk to the bank', 4, null, false, null, []], ['socialiser', 'socialiser', 'own', 'Share one home with a friend', 0, null, false, 'week', []], ['community', 'community', 'own', 'Tell the committee about our page', 3, null, false, null, []], ['advertiser', 'advertiser', 'own', 'Choose a new photo for the advert', 2, null, false, null, []], ['buyersagent', 'buyersagent', 'own', 'Send Mia five homes', 0, null, true, null, []],
    ];

    public function order(): int
    {
        return 72;
    }

    public function samples(Cast $cast): void {}

    public function add(): void
    {
        $at = User::query()->whereLike('email', '%'.Cast::DOMAIN)->pluck('id', 'email');
        $id = fn (string $key): ?int => $at[$key.Cast::DOMAIN] ?? null;

        if ($id('agent') === null || Job::query()->whereIn('for_user_id', $at->values())->exists()) {
            return;
        }

        $agency = DB::table('agencies')->where('owner_id', $id('agency'))->value('id');

        foreach (self::JOBS as [$for, $by, $kind, $title, $days, $time, $isUrgent, $repeats, $steps]) {
            if ($id($for) !== null) {
                $job = Job::query()->create(['for_user_id' => $id($for), 'by_user_id' => $id($by), 'agency_id' => in_array($kind, ['team', 'client'], true) ? $agency : null, 'kind' => $kind, 'title' => $title, 'due_on' => Job::today()->addDays($days)->toDateString(), 'due_at' => $time, 'is_urgent' => $isUrgent, 'repeats' => $repeats, 'steps' => array_map(fn (string $text, int $place): array => ['text' => $text, 'done' => $place === 0], $steps, array_keys($steps))]);

                if ($title === 'Check the contract dates') {
                    $job->update(['asked_at' => now()]);
                    $job->notes()->create(['user_id' => $id($for), 'words' => 'Do you mean the finance date or the settlement?', 'created_at' => now()->subHours(3)]);
                }
            }
        }

        foreach (range(1, 9) as $ago) {
            Job::query()->create(['for_user_id' => $id($ago % 3 === 0 ? 'agent2' : 'agent'), 'by_user_id' => $id('agency'), 'agency_id' => $agency, 'kind' => 'team', 'title' => ['Call the seller', 'Send the brochure', 'Answer the new leads'][$ago % 3], 'due_on' => Job::today()->subDays($ago)->toDateString(), 'done_at' => now()->subDays($ago), 'done_by' => $id('agent')]);
        }
    }
}
