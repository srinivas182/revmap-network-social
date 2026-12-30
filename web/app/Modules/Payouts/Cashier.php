<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Models\User;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\People\Contracts\BusinessRegister;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Moves money from a wallet to a bank, one careful step at a time. Every step can be tried again without paying twice. */
final readonly class Cashier
{
    public function __construct(private Settings $settings, private Features $features, private Tax $tax, private Papers $papers, private Ledger $ledger, private BusinessRegister $register, private Credentials $credentials, private News $news, private Audit $audit, private GroupAccounts $groups) {}

    public function ask(User $user, int $gross): Withdrawal
    {
        $made = DB::transaction(function () use ($user, $gross): Withdrawal {
            // Two presses at once wait for each other here, so the same money cannot leave twice.
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $profile = $this->mayAsk($user, $gross);
            $sum = $this->tax->of($profile, $gross);
            $made = Withdrawal::query()->create([
                'user_id' => $user->id, 'request_id' => (string) Str::uuid(), 'status' => 'asked', 'gross' => $gross, 'gst' => $sum['gst'], 'gst_on_top' => $sum['onTop'], 'held' => $sum['held'], 'net' => $sum['net'], 'paper' => $sum['paper'], 'bank_mark' => $profile->bank_mark, 'from_at' => $this->from($profile),
                'to' => [...$profile->bank, 'legal' => $profile->name, 'kind' => $profile->kind, 'abn' => $profile->abn, 'gst' => $profile->gst, 'statement' => $profile->statement, 'address' => $profile->address],
            ]);
            $this->stand($made, 'out', 'To your bank account ending in '.$profile->bank_end);

            return $made;
        });
        $this->audit->record('payout.asked', "user:{$user->id}", after: ['number' => $made->number(), 'money' => $gross / 100]);

        return $made;
    }

    /** Says no with a reason, or gives the details to pay to. */
    public function mayAsk(User $user, int $gross): Profile
    {
        $profile = Profile::query()->where('user_id', $user->id)->first();
        $this->refuseIf($profile === null, 'Tell us your tax and bank details first.');
        $this->refuseIf($profile->status !== 'ok', 'We still check your details. You hear from us soon.');
        $ready = $this->ledger->of($user->id)[Account::Ready->value];
        $this->refuseIf($gross > $ready, 'There is not that much in your wallet.');
        $least = (int) $this->settings->get('payouts.least') * 100;
        $this->refuseIf($gross < $least, 'The smallest payment is '.self::money($least).'.');
        $most = (int) $this->settings->get('payouts.most') * 100;
        $week = (int) Withdrawal::query()->where('user_id', $user->id)->whereNotIn('status', ['cancelled', 'failed'])->where('created_at', '>', now()->subWeek())->sum('gross');
        $this->refuseIf($week + $gross > $most, 'You can move up to '.self::money($most).' in a week. Ask SRE if you need more.');

        return $profile;
    }

    /** A new bank account waits a few days, so a thief who changed it gets nothing. */
    public function from(Profile $profile): CarbonImmutable
    {
        return $profile->bank_at->addDays((int) $this->settings->get('payouts.bank-days'))->max(CarbonImmutable::now());
    }

    /** SRE called the member, and the new bank account is really theirs. Then this one payment need not wait. */
    public function skipWait(Withdrawal $one, User $by, string $reason): void
    {
        $this->refuseIf($one->user_id === $by->id, 'This payment is for you. Another person must do this.');
        $this->refuseIf($one->status !== 'asked', 'This payment is already being made.');
        $one->update(['from_at' => CarbonImmutable::now()]);
        $this->audit->record('payout.wait-skipped', "user:{$one->user_id}", reason: $reason, after: ['number' => $one->number()]);
    }

    public function cancel(Withdrawal $one): void
    {
        DB::transaction(function () use ($one): void {
            $now = Withdrawal::query()->lockForUpdate()->findOrFail($one->id);
            $this->refuseIf($now->status !== 'asked', 'This payment is already being made.');
            $now->update(['status' => 'cancelled']);
            $this->stand($now, 'returned', 'You cancelled the payment');
        });
    }

    /**
     * The first person puts payments together.
     *
     * @param  list<int>  $ids
     */
    public function prepare(array $ids, User $by): Batch
    {
        foreach (Withdrawal::query()->whereKey($ids)->where('status', 'asked')->get() as $one) {
            $this->stillTrue($one);
        }

        $batch = DB::transaction(function () use ($ids, $by): Batch {
            $all = Withdrawal::query()->with('user')->whereKey($ids)->where('status', 'asked')->where('from_at', '<=', now())->orderBy('id')->lockForUpdate()->get();
            $this->refuseIf($all->isEmpty(), 'Nothing is left to pay. Look at the list again.', 'ids');
            $this->refuseIf($all->pluck('user_id')->intersect([$by->id, ...$this->groups->managed($by->id)])->isNotEmpty(), 'One of these payments is for you or a group you manage. Another person must prepare it.', 'ids');
            $cents = (int) $all->sum('net');
            $most = (int) $this->settings->get('payouts.batch-most') * 100;
            $this->refuseIf($cents > $most, 'Together this is '.self::money($cents).'. The most at once is '.self::money($most).'. Choose fewer.', 'ids');
            $large = (int) $this->settings->get('payouts.large') * 100;
            $batch = Batch::query()->create(['request_id' => (string) Str::uuid(), 'status' => 'prepared', 'people' => $all->count(), 'cents' => $cents, 'needs' => $all->max('net') >= $large ? 2 : 1, 'prepared_by' => $by->id]);
            Withdrawal::query()->whereKey($all->modelKeys())->update(['status' => 'prepared', 'batch_id' => $batch->id]);

            return $batch;
        });
        $this->audit->record('payout.prepared', "batch:{$batch->id}", after: ['people' => $batch->people, 'money' => $batch->cents / 100]);

        return $batch;
    }

    /** Another person agrees. With the last yes, the money goes. */
    public function agree(Batch $batch, User $by): Batch
    {
        $this->refuseIf(! $this->canSend(), 'Payments to the bank are not ready. See what is missing on this page.');
        $now = DB::transaction(function () use ($batch, $by): Batch {
            $now = Batch::query()->lockForUpdate()->findOrFail($batch->id);
            $this->refuseIf($now->status !== 'prepared', 'Someone has already decided this.');
            $this->refuseIf(in_array($by->id, $now->hands(), true), 'You already had a part in this. Another person must agree.');
            $people = Withdrawal::query()->where('batch_id', $now->id)->pluck('user_id');
            $this->refuseIf($people->intersect([$by->id, ...$this->groups->managed($by->id)])->isNotEmpty(), 'One of these payments is for you or a group you manage. Another person must agree.');

            foreach ($people as $id) {
                $this->refuseIf($this->ledger->of((int) $id)[Account::Ready->value] < 0, 'A customer got money back, and the wallet of one person is below zero now. Send this back, and leave that person out.');
            }

            $now->agreed_by === null ? $now->agreed_by = $by->id : $now->agreed_too_by = $by->id;

            if (count($now->hands()) > $now->needs) {
                $now->status = 'sending';
                $now->agreed_at = CarbonImmutable::now();
                Withdrawal::query()->where('batch_id', $now->id)->update(['status' => 'sending']);
            }

            $now->save();

            return $now;
        });
        $this->audit->record('payout.agreed', "batch:{$now->id}", after: ['money' => $now->cents / 100]);
        $now->status === 'sending' && SendBatch::dispatch($now->id);

        return $now;
    }

    public function back(Batch $batch, string $reason): void
    {
        DB::transaction(function () use ($batch, $reason): void {
            $now = Batch::query()->lockForUpdate()->findOrFail($batch->id);
            $this->refuseIf($now->status !== 'prepared', 'Someone has already decided this.', 'reason');
            $now->update(['status' => 'back', 'reason' => $reason, 'agreed_by' => null]);
            Withdrawal::query()->where('batch_id', $now->id)->update(['status' => 'asked', 'batch_id' => null]);
        });
        $this->audit->record('payout.sent-back', "batch:{$batch->id}", reason: $reason);
    }

    /** Something was in the way. The same numbers go again, so Airwallex pays nobody twice. */
    public function again(Batch $batch): void
    {
        if (Batch::query()->whereKey($batch->id)->where('status', 'stuck')->update(['status' => 'sending', 'problem' => null, 'updated_at' => now()]) === 1) {
            $this->audit->record('payout.again', "batch:{$batch->id}");
            SendBatch::dispatch($batch->id);
        }
    }

    /** Gives up on a batch that never went. Only when Airwallex says that it still lies there, or never came. */
    public function stop(Batch $batch, Airwallex $bank, string $reason): void
    {
        $this->refuseIf($batch->status !== 'stuck', 'Only a payment that stopped can be taken back.', 'reason');
        $theirs = $batch->outside_id === null ? $bank->find($batch->request_id) : $bank->batch($batch->outside_id);
        $this->refuseIf($theirs !== null && ($theirs['status'] ?? '') !== 'DRAFTING', 'Airwallex already has this payment, so it cannot be taken back here.', 'reason');
        $theirs === null || $bank->drop((string) $theirs['id']);
        DB::transaction(function () use ($batch, $reason): void {
            $now = Batch::query()->lockForUpdate()->findOrFail($batch->id);
            $this->refuseIf($now->status !== 'stuck', 'Someone has already decided this.', 'reason');
            $now->update(['status' => 'back', 'reason' => $reason]);
            Withdrawal::query()->where('batch_id', $now->id)->where('status', 'sending')->update(['status' => 'asked', 'batch_id' => null, 'request_id' => DB::raw('gen_random_uuid()')]);
        });
        $this->audit->record('payout.stopped', "batch:{$batch->id}", reason: $reason);
    }

    /** SRE says no to one payment before it goes. The money goes back to the wallet. */
    public function refuse(Withdrawal $one, string $reason): void
    {
        $this->fail($one, $reason, ['asked']);
        $this->audit->record('payout.refused', "user:{$one->user_id}", after: ['number' => $one->number()], reason: $reason);
    }

    public function arrived(Withdrawal $one): void
    {
        $isNew = DB::transaction(function () use ($one): bool {
            $now = Withdrawal::query()->lockForUpdate()->findOrFail($one->id);

            if ($now->status !== 'sent') {
                return false;
            }

            $now->update(['status' => 'paid', 'paid_at' => now()]);
            $this->stand($now, 'paid', 'In the bank');
            $this->papers->issue($now, $now->paper);

            return true;
        });
        $isNew && $this->news->arrived($one->refresh());
    }

    /**
     * It did not arrive, or the bank sent it back later. The money is in the wallet again.
     *
     * @param  list<string>  $from  the states in which this may still happen
     */
    public function fail(Withdrawal $one, string $reason, array $from = ['sending', 'sent', 'paid']): void
    {
        $isNew = DB::transaction(function () use ($one, $reason, $from): bool {
            $now = Withdrawal::query()->lockForUpdate()->findOrFail($one->id);

            if (! in_array($now->status, $from, true)) {
                return false;
            }

            $wasPaid = $now->status === 'paid';
            $now->update(['status' => 'failed', 'reason' => mb_substr($reason, 0, 300), 'returned_at' => now()]);
            $this->stand($now, 'returned', 'The payment did not go through');
            $wasPaid && $this->papers->issue($now, 'adjustment');

            return true;
        });
        $isNew && $this->news->failed($one->refresh());
    }

    /**
     * What must be ready before money can leave. Empty when it is.
     *
     * @return list<string>
     */
    public function missing(): array
    {
        $keys = $this->credentials->for('airwallex');

        return array_values(array_filter([
            trim((string) $this->settings->real('payouts.accountant')) === '' ? 'The name of the accountant who approved the tax rules, in Settings.' : null,
            blank($this->settings->real('billing.seller-name')) || blank($this->settings->real('billing.seller-abn')) ? 'The business name and ABN on invoices, in Settings.' : null,
            $keys === null ? 'Airwallex, in Integrations.' : null,
            $this->features->enabled('payouts.send') ? null : 'The switch "Send money to the bank".',
        ]));
    }

    public function canSend(): bool
    {
        return $this->missing() === [];
    }

    /** The register is asked again just before paying, because an ABN can end and GST can stop. */
    private function stillTrue(Withdrawal $one): void
    {
        $found = $one->to['abn'] === null ? null : $this->register->look($one->to['abn']);

        if ($found === null || ($found['active'] && $found['gst'] === $one->to['gst'])) {
            return;
        }

        Profile::query()->where('user_id', $one->user_id)->update(['status' => 'refused', 'reason' => $found['active'] ? 'Your GST registration changed. Please go through your details again.' : 'The register says that your ABN is not active. Please go through your details again.']);
        $this->fail($one, $found['active'] ? 'Your GST registration changed. Please go through your tax details again.' : 'Your ABN is not active any more. Please go through your tax details again.', ['asked']);
    }

    private function stand(Withdrawal $one, string $code, string $words): void
    {
        $top = $one->gst_on_top ? $one->gst : 0;
        $this->ledger->stand("payout:{$one->id}", match ($code) {
            'out' => [new Balance(Account::Ready, -$one->gross, $one->user_id, $words), new Balance(Account::Leaving, $one->gross, $one->user_id)],
            'paid' => [new Balance(Account::Ready, -$one->gross, $one->user_id), new Balance(Account::Paid, $one->net, $one->user_id), new Balance(Account::Withheld, $one->held, $one->user_id), new Balance(Account::Gst, -$top, $one->user_id)],
            default => [],
        }, $code, "{$one->number()}: {$words}");
    }

    /** @phpstan-assert false $when */
    private function refuseIf(bool $when, string $words, string $field = 'amount'): void
    {
        if ($when) {
            throw ValidationException::withMessages([$field => $words]);
        }
    }

    public static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }
}
