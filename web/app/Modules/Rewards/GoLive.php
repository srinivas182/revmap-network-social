<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Models\User;
use App\Platform\Audit\Audit;
use App\Platform\Settings\Settings;
use App\Platform\Work\SensitiveChange;
use Illuminate\Support\Facades\DB;

/** Makes a rule count from now on, after a second person agreed. */
final class GoLive implements SensitiveChange
{
    public function __construct(private readonly Settings $settings, private readonly Audit $audit) {}

    /** What still stands in the way, in one line, or null. */
    public function problem(RewardRule $rule): ?string
    {
        $other = RewardRule::query()->where('status', 'live')->get()->first(fn (RewardRule $one): bool => $one->series !== $rule->series && $one->meets($rule));

        return match (true) {
            $rule->status !== 'draft' => 'This version was live already. Make a new version.',
            $rule->tried_at === null => 'Try it on past payments first.',
            blank($this->settings->get('rewards.advice')) => 'Write in the settings which lawyer approved paying rewards, and when.',
            $other !== null => "“{$other->name}” already divides this money. Stop it first.",
            default => null,
        };
    }

    public function apply(array $data, User $asker): string
    {
        return DB::transaction(function () use ($data, $asker): string {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['rewards.live']);
            $rule = RewardRule::query()->lockForUpdate()->findOrFail((int) $data['rule']);
            $problem = $this->problem($rule) ?? ($rule->updated_at->getTimestamp() === (int) $data['at'] ? null : 'The rule was changed after you were asked. Ask again.');
            abort_if($problem !== null, 409, (string) $problem);
            RewardRule::query()->where(['series' => $rule->series, 'status' => 'live'])->update(['status' => 'ended', 'ended_at' => now()]);
            $rule->update(['status' => 'live', 'live_at' => now(), 'approved_by' => $asker->id]);
            $this->audit->record('reward.rule-live', "reward-rule:{$rule->id}", after: ['name' => $rule->name, 'version' => $rule->version, 'terms' => $rule->terms], reason: (string) ($data['reason'] ?? ''));

            return "“{$rule->name}” counts from now on.";
        });
    }
}
