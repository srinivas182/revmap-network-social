<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Payouts\Contracts\OrganisationPayouts;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Audit\Audit;
use App\Platform\Settings\Settings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** What needs two managers: money, the bank account, and who else may manage. */
final readonly class Desk
{
    public function __construct(private OrganisationPayouts $payouts, private ShareTrail $trail, private Notifier $notifier, private Messenger $messenger, private Settings $settings, private Audit $audit) {}

    /** @return Collection<int, Person> */
    public function managers(Group $group): Collection
    {
        return $group->people()->with('user')->where(['role' => 'manager', 'status' => 'active'])->orderBy('id')->get();
    }

    /** @param array<string, mixed> $data */
    public function ask(Group $group, User $by, string $kind, string $words, array $data): Ask
    {
        $others = $this->managers($group)->where('user_id', '<>', $by->id);
        $this->refuseIf($others->isEmpty(), 'A group needs two managers for this. Invite another one first.');
        $this->refuseIf($group->status === 'stopped', 'SRE stopped this group. Ask SRE for help.');
        $this->refuseIf(Ask::query()->where(['group_id' => $group->id, 'kind' => $kind, 'status' => 'waiting'])->exists(), 'One of these already waits for a yes.');
        $ask = Ask::query()->create(['group_id' => $group->id, 'kind' => $kind, 'words' => mb_substr($words, 0, 300), 'data' => $data, 'status' => 'waiting', 'asked_by' => $by->id]);
        $this->audit->record("group.asked-{$kind}", "group:{$group->id}");

        foreach ($others as $one) {
            $title = "{$group->name}: {$by->name} needs your yes";
            $one->user === null || $this->notifier->tell($one->user, new Alert(AlertKind::Group, "group-ask.{$ask->id}", $title, $words, "/group?id={$group->id}", new Letter($title, 'We need your yes', $one->user->firstName(), ["{$by->name} asks: {$words}.", 'Nothing happens until another manager agrees. If you do not know about this, say no and call them.'], button: 'Look at it', link: url("/group?id={$group->id}"), key: 'groups.yes')));
        }

        return $ask;
    }

    /** Another manager says yes or no. */
    public function decide(Ask $ask, Group $group, User $by, bool $ok, ?string $reason): void
    {
        $me = $this->managers($group)->firstWhere('user_id', $by->id);
        abort_if($me === null, 403);
        $days = (int) $this->settings->get('groups.manager-days');

        if ($ok) {
            $this->refuseIf($ask->asked_by === $by->id, 'You asked for this. Another manager must agree.');
            // One person with two accounts is not two people.
            $this->refuseIf(in_array($by->id, $this->trail->sharesDeviceWith($ask->asked_by), true), 'You used the same browser as the manager who asked. Another manager must agree, or ask SRE.');
            $this->refuseIf($me->since !== null && $me->since->addDays($days)->isFuture() && $group->live_at !== null, "New managers can agree after {$days} days.");
        }

        DB::transaction(function () use ($ask, $group, $by, $ok, $reason): void {
            $now = Ask::query()->lockForUpdate()->findOrFail($ask->id);
            $this->refuseIf($now->status !== 'waiting', 'Someone has already decided this.');
            $now->update(['status' => $ok ? 'agreed' : 'no', 'decided_by' => $by->id, 'decided_at' => now(), 'reason' => $reason]);
            $ok && $this->act($now, $group);
        });
        $this->audit->record($ok ? "group.agreed-{$ask->kind}" : "group.refused-{$ask->kind}", "group:{$group->id}", reason: $reason);
        $asker = $by->id === $ask->asked_by ? null : User::query()->find($ask->asked_by);
        $asker === null || $this->notifier->tell($asker, new Alert(AlertKind::Group, "group-ask.{$ask->id}.done", $ok ? "{$by->name} agreed" : "{$by->name} said no", $reason ?? $ask->words, "/group?id={$group->id}"));
    }

    private function act(Ask $ask, Group $group): void
    {
        $data = $ask->data;

        match ($ask->kind) {
            'pay' => $this->payouts->ask($group->account, (int) $data['cents']),
            'bank' => $this->payouts->save($group->account, $data),
            'add' => $this->invite($group, (string) $data['email'], $ask->asked_by),
            'remove' => $this->managers($group)->count() > 2 ? $group->people()->whereKey((int) $data['person'])->delete() : $this->refuseIf(true, 'A group needs two managers. Invite another one first.'),
            default => null,
        };
    }

    public function invite(Group $group, string $email, int $by): void
    {
        $token = Str::random(40);
        $person = $group->people()->where(['email' => $email, 'status' => 'invited'])->first() ?? $group->people()->make(['email' => $email, 'role' => 'manager', 'status' => 'invited']);
        $person->fill(['token' => $token, 'invited_by' => $by])->save();
        $name = User::query()->whereKey($by)->value('name');
        $this->messenger->email($email, new Letter("Help look after {$group->name}", "Help look after {$group->name}", 'there', ["{$name} asks you to be a manager of {$group->name} on Social Real Estate.", 'The group raises money when people share homes. Two managers must agree before any money moves, and it can only go to the bank account of the group.'], button: 'See the invitation', link: url("/group/join/{$token}"), note: 'Do you not know them? Then do nothing. The invitation ends after 14 days.', key: 'groups.invite'));
    }

    /** Everyone who manages it hears when someone new can. */
    public function joined(Group $group, User $user): void
    {
        foreach ($this->managers($group)->where('user_id', '<>', $user->id) as $one) {
            $one->user === null || $this->notifier->tell($one->user, new Alert(AlertKind::Group, "group-joined.{$group->id}.{$user->id}", "{$user->name} is a manager of {$group->name} now", 'If you do not know them, tell SRE.', "/group?id={$group->id}"));
        }
    }

    private function refuseIf(bool $when, string $words): void
    {
        if ($when) {
            throw ValidationException::withMessages(['ask' => $words]);
        }
    }
}
