<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Models\User;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleSource;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;

/** A few workflows with some history, so a tester sees what a good one looks like. */
final readonly class WorkflowsSamples implements AddsSamples, ProvidesSamples
{
    /** who, role, which ready one, on */
    private const FLOWS = [['agent', Role::Agent, 'no-lead-lost', true], ['agent', Role::Agent, 'visit-ready', false], ['agency', Role::Agency, 'team-watch', true], ['agency', Role::Agency, 'week-start', true], ['seller', Role::Seller, 'agent-answers', true], ['socialiser', Role::Socialiser, 'share-week', true], ['advertiser', Role::Advertiser, 'business-lead', true]];

    private const PAST = [['New lead: Ben Taylor', 2, 'stopped'], ['New lead: Ana Bell', 5, 'done'], ['New lead: Tom Reed', 6, 'stopped'], ['New lead: Zara King', 9, 'done']];

    public function __construct(private RoleSource $roles) {}

    public function order(): int
    {
        return 76;
    }

    public function samples(Cast $cast): void {}

    public function add(): void
    {
        $people = User::query()->whereLike('email', '%'.Cast::DOMAIN)->get()->keyBy('email');

        if ($people->isEmpty() || Workflow::query()->whereIn('user_id', $people->pluck('id'))->exists()) {
            return;
        }

        foreach (self::FLOWS as [$who, $role, $key, $on]) {
            $user = $people->get($who.Cast::DOMAIN);
            $context = $user === null ? null : collect($this->roles->all($user))->first(fn ($one): bool => $one->role === $role);
            $ready = Ready::all()[$key];

            if ($user === null || $context === null) {
                continue;
            }

            $flow = Workflow::query()->create([...array_intersect_key($ready, array_flip(['name', 'trigger', 'is_team', 'checks', 'steps', 'clock'])), 'user_id' => $user->id, 'role' => $role, 'agency_id' => $context->agencyId, 'is_on' => $on, 'turned_on_at' => $on ? now() : null]);

            foreach ($key === 'no-lead-lost' || $key === 'team-watch' ? self::PAST : [] as $at => [$title, $days, $status]) {
                $isDone = $status === 'done';
                Run::query()->create(['workflow_id' => $flow->id, 'source' => "sample.{$at}", 'about_id' => $user->id, 'facts' => ['title' => $title, 'link' => '/leads'], 'status' => $status, 'at_step' => $isDone ? 3 : 1, 'done' => $isDone ? 1 : 0, 'saved' => $isDone ? 2 : 0, 'created_at' => now()->subDays($days), 'finished_at' => now()->subDays($days)->addHours(2),
                    'log' => [['at' => now()->subDays($days)->toIso8601String(), 'words' => 'Waited two hours.', 'ok' => true], ['at' => now()->subDays($days)->addHours(2)->toIso8601String(), 'words' => $isDone ? "Nobody looked at it yet, so it went on. Gave you a task: Answer this lead: {$title}" : 'Someone looked at it already, so it stopped here.', 'ok' => true]]]);
            }
        }
    }
}
