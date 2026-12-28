<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Settings\Settings;
use Illuminate\Console\Command;

/** Every few minutes: reminders that are due, and one email about people who wait too long. */
final class Rounds extends Command
{
    protected $signature = 'leads:rounds';

    protected $description = 'Send reminders, and tell people about leads nobody has answered';

    public function handle(Settings $settings, Alerts $alerts, AgencyDirectory $directory): int
    {
        foreach (Lead::query()->whereNotNull('remind_at')->whereNull('reminded_at')->whereNull('ended_at')->where('remind_at', '<=', now())->limit(500)->get() as $lead) {
            $user = $this->owner($lead, $directory);
            $user === null || $alerts->reminder($user, $lead);
            $lead->update(['reminded_at' => now()]);
        }

        // Nobody is woken at night because a lead got late.
        if (! in_array(now('Australia/Melbourne')->hour, range(8, 19), true)) {
            return self::SUCCESS;
        }

        $minutes = (int) $settings->get('leads.nudge-minutes');

        // Soon after it came, a short alert. A lead that waited the whole night is late already, and has its own.
        foreach ($minutes === 0 ? [] : Lead::query()->unanswered()->whereNull('nudged_at')->whereNull('cleared_at')->whereBetween('created_at', [now()->subHours((int) $settings->get('leads.late-hours')), now()->subMinutes($minutes)])->limit(500)->get() as $lead) {
            $user = $this->owner($lead, $directory);
            $user === null || $alerts->nudge($user, $lead);
            $lead->update(['nudged_at' => now()]);
        }

        $late = Lead::query()->unanswered()->whereNull('late_told_at')->whereNull('cleared_at')->where('created_at', '<', now()->subHours((int) $settings->get('leads.late-hours')))->orderByDesc('score')->limit(2000)->get();

        foreach ($late->groupBy(fn (Lead $one): string => $one->agent_id === null ? $one->board : "u{$one->agent_id}") as $group) {
            $user = $this->owner($group->firstOrFail(), $directory);
            $user === null || $alerts->late($user, $group->count(), array_values($group->map(fn (Lead $one): string => $one->name)->all()));
            Lead::query()->whereKey($group->modelKeys())->update(['late_told_at' => now()]);
        }

        return self::SUCCESS;
    }

    private function owner(Lead $lead, AgencyDirectory $directory): ?User
    {
        $id = $lead->agent_id ?? (preg_match('/^a:(\d+)$/', $lead->board, $part) === 1 ? $directory->owner((int) $part[1]) : null);

        return $id === null ? null : User::query()->whereKey($id)->first();
    }
}
