<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Audit\Audit;
use App\Platform\Roles\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Sending details, deciding on them, and keeping licences up to date. */
final class Checks
{
    public function __construct(
        private readonly People $people,
        private readonly AbnRegister $register,
        private readonly Documents $documents,
        private readonly Messenger $messenger,
        private readonly Audit $audit,
    ) {}

    /** Letters and numbers only, so "076 543-L" and "076543L" are one licence. */
    private const PLAIN = "upper(regexp_replace(licence_number, '[^A-Za-z0-9]', '', 'g'))";

    /**
     * A licence is of one person, and an ABN of one agency or group. The same person may use theirs in each of their roles.
     *
     * @return array<string, string> what is wrong, by field
     */
    public function taken(Membership $membership, string $abn, ?string $licence, ?string $state): array
    {
        $of = [Role::Agent, Role::PropertyManager, Role::BuyersAgent];
        $kin = in_array($membership->role, $of, true) ? $of : [$membership->role];
        $wrong = [];
        $plain = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $licence));

        if ($membership->role->needsLicence() && $plain !== '' && $this->others($membership, $kin)->where('licence_state', $state)->whereRaw(self::PLAIN.' = ?', [$plain])->exists()) {
            $wrong['licence_number'] = 'Another account uses this licence already. Check the number. If the licence is yours, write to SRE Support.';
        }

        if (! in_array($membership->role, $of, true) && $this->others($membership, $kin)->where('abn', $abn)->exists()) {
            $wrong['abn'] = 'Another account uses this ABN already. Ask the owner to invite you to the team, or write to SRE Support.';
        }

        return $wrong;
    }

    /** @return list<string> others with the same ABN, for the person at SRE who decides */
    public function sameAbn(Check $check): array
    {
        return array_values($this->others($check->membership, Role::cases())->where('abn', $check->abn)->with('membership.user:id,name')->limit(20)->get()->map(fn (Check $one): string => "{$one->membership->user->name}, {$one->membership->role->label()}")->unique()->take(5)->all());
    }

    /**
     * Details that count now, of other people.
     *
     * @param  list<Role>  $roles
     * @return Builder<Check>
     */
    private function others(Membership $membership, array $roles): Builder
    {
        return Check::query()->whereIn('status', ['waiting', 'approved'])->whereHas('membership', fn (Builder $one) => $one->where('user_id', '<>', $membership->user_id)->where('status', '<>', 'ended')->whereIn('role', array_map(fn (Role $role): string => $role->value, $roles)));
    }

    /**
     * @param  array{business_name?: string|null, abn: string, licence_number?: string|null, licence_state?: string|null, licence_expires_on?: string|null, register_link?: string|null, portal_link?: string|null, website_link?: string|null}  $details
     * @param  array<string, UploadedFile>  $files
     */
    public function send(Membership $membership, array $details, array $files): Check
    {
        $result = $this->register->look($details['abn']);

        $check = DB::transaction(function () use ($membership, $details, $files, $result): Check {
            // A newer check replaces one that is still waiting.
            $membership->checks()->whereIn('status', ['waiting', 'more'])->update(['status' => 'replaced']);
            $check = $membership->checks()->create([...$details, 'status' => 'waiting', 'abn_result' => $result]);

            foreach ($files as $kind => $file) {
                $this->documents->store($check, $kind, $file);
            }

            if ($membership->role === Role::Agency) {
                $agency = $membership->agency ?? new Agency(['owner_id' => $membership->user_id]);
                $agency->fill(['name' => (string) ($details['business_name'] ?? ''), 'abn' => $details['abn']])->save();
                $membership->update(['agency_id' => $agency->id]);
            }

            // Someone renewing a licence keeps working while we look.
            if ($membership->status !== 'active') {
                $this->people->setStatus($membership, 'waiting');
            }

            return $check;
        });

        // Adverts are approved one by one later, so a live ABN is enough to start.
        if ($membership->role === Role::Advertiser && ($result['active'] ?? false)) {
            $this->decide($check, 'approved', null, null);
        }

        $this->vouched($check->refresh());

        return $check;
    }

    /** The agency said yes to this agent, so the role opens with the details that are here. */
    public function vouched(Check $check, ?User $by = null): void
    {
        $membership = $check->membership()->with('agency')->firstOrFail();

        if ($check->status !== 'waiting' || $membership->agency_id === null || ! in_array($membership->role, AgencyRequests::ROLES, true) || ! app(RoleRules::class)->throughAgency()) {
            return;
        }

        $this->decide($check, 'approved', "{$membership->agency?->name} said yes", $by);
    }

    public function decide(Check $check, string $decision, ?string $reason, ?User $by): void
    {
        $membership = $check->membership;

        DB::transaction(function () use ($check, $membership, $decision, $reason, $by): void {
            $locked = Check::query()->lockForUpdate()->findOrFail($check->id);
            abort_unless(in_array($locked->status, ['waiting', 'more'], true), 409, 'Someone has already decided this.');

            $check->update(['status' => $decision, 'reason' => $reason, 'decided_by' => $by?->id, 'decided_at' => now()]);

            if ($decision === 'approved') {
                $membership->update(['licence_expires_on' => $check->licence_expires_on]);
            }

            if ($decision === 'approved' || $membership->status !== 'active') {
                $this->people->setStatus($membership, ['approved' => 'active', 'refused' => 'refused', 'more' => 'more'][$decision], $reason);
            }

            $this->audit->record("check.{$decision}", 'user:'.$membership->user_id, after: ['role' => $membership->role->value], reason: $reason);
        });

        $user = $membership->user;
        $role = $membership->role->label();
        $this->messenger->email($user->email, match ($decision) {
            'approved' => new Letter("You are approved as {$role}", 'You are approved', $user->firstName(), ["Your {$role} role is ready. Everything is open for you now."], button: 'Open your dashboard', link: url('/dashboard'), key: 'people.approved'),
            'more' => new Letter('We need one more thing', 'Almost there', $user->firstName(), ["To approve you as {$role}, we need a little more:", (string) $reason], button: 'Add it now', link: url("/checks/{$membership->id}"), key: 'people.more'),
            default => new Letter("About your {$role} role", 'We could not approve this role', $user->firstName(), ["We could not approve you as {$role}.", (string) $reason, 'You can correct the details and send them again. Your member account still works.'], button: 'See your details', link: url("/checks/{$membership->id}"), key: 'people.refused'),
        });
    }

    /** Reminds people 30 and 7 days before a licence ends, and pauses the role when it does. */
    public function followLicences(): void
    {
        foreach ([30, 7] as $days) {
            Membership::query()->with('user')->where('status', 'active')->whereDate('licence_expires_on', today()->addDays($days))
                ->each(fn (Membership $membership) => $this->messenger->email($membership->user->email, new Letter(
                    "Your licence ends in {$days} days", 'Time to renew your licence', $membership->user->firstName(),
                    ["The licence for your {$membership->role->label()} role ends on {$membership->licence_expires_on?->format('j F Y')}. Send the new one and nothing stops."],
                    button: 'Send the new licence', link: url("/checks/{$membership->id}"),
                    key: 'people.licence-ends',
                )));
        }

        Membership::query()->with('user')->where('status', 'active')->whereDate('licence_expires_on', '<', today())
            ->each(function (Membership $membership): void {
                $this->people->setStatus($membership, 'paused', 'The licence ended');
                $this->messenger->email($membership->user->email, new Letter(
                    'Your role is paused', 'Your licence has ended', $membership->user->firstName(),
                    ["We paused your {$membership->role->label()} role because the licence date has passed. Nothing is deleted. Send the new licence to carry on."],
                    button: 'Send the new licence', link: url("/checks/{$membership->id}"),
                    key: 'people.paused',
                ));
            });
    }
}
