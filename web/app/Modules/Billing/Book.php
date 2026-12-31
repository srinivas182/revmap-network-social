<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Platform\Audit\Audit;
use App\Platform\Events\EventRecorder;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Writes bills, and marks them paid or not. A bill is never paid twice: a second payment goes straight back. */
final class Book
{
    /** Days after the first try. */
    private const AGAIN = [1, 3, 5, 7];

    public function __construct(private readonly Settings $settings, private readonly EventRecorder $events, private readonly Fees $fees, private readonly Post $post, private readonly Audit $audit) {}

    public function gst(int $total): int
    {
        return $this->settings->get('billing.gst') ? intdiv($total * 2 + 11, 22) : 0;
    }

    /** The next number, with no gaps. */
    public static function number(string $kind): string
    {
        $last = DB::selectOne('update bill_numbers set last = last + 1 where kind = ? returning last', [$kind])->last;

        return ($kind === 'bill' ? 'SRE-' : 'SRE-R').str_pad((string) $last, 5, '0', STR_PAD_LEFT);
    }

    /** From here on it is a real invoice, with the names of the day. */
    public function issue(Bill $bill): void
    {
        $payer = $bill->payer;
        $bill->fill([
            'number' => self::number('bill'), 'issued_on' => Product::today(), 'due_on' => $bill->due_on ?? Product::today(),
            'seller' => ['name' => (string) $this->settings->get('billing.seller-name'), 'abn' => $this->settings->get('billing.seller-abn'), 'address' => $this->settings->get('billing.seller-address'), 'email' => $this->settings->get('billing.seller-email'), 'gst' => (bool) $this->settings->get('billing.gst')],
            'buyer' => ['name' => $payer->name, 'abn' => $payer->abn, 'email' => $payer->email],
        ])->save();
    }

    /** @param array<string, mixed>|null $intent Stripe's payment, or null when nothing had to be paid */
    public function settle(int $billId, ?array $intent): string
    {
        return DB::transaction(function () use ($billId, $intent): string {
            $bill = Bill::query()->lockForUpdate()->findOrFail($billId);
            $id = $intent['id'] ?? null;

            if ($bill->status === 'paid' || $bill->status === 'cancelled') {
                if ($id === null || $id === $bill->intent) {
                    return 'same';
                }

                // The person paid an order that was already paid or replaced. They never have to ask for this money.
                $this->refundExtra($bill, $id);

                return 'extra';
            }

            if ($intent !== null && ((int) ($intent['amount_received'] ?? 0) !== $bill->total || ($intent['currency'] ?? '') !== 'aud')) {
                throw new RuntimeException("Payment {$id} does not match bill {$bill->id}.");
            }

            $isSale = in_array($bill->status, ['cart', 'lender'], true);
            $method = $this->method($intent);
            $bill->fill(['status' => 'paid', 'paid_at' => now(), 'intent' => $id, 'paid_with' => $method['label'] ?? null, 'try_at' => null, 'problem' => null]);
            $isSale ? $this->issue($bill) : $bill->save();

            // Kept only when the person agreed to later payments.
            if ($method !== null && ($intent['setup_future_usage'] ?? null) === 'off_session') {
                $bill->payer->update(['method' => $method]);
            }

            if ($isSale) {
                $this->sell($bill);
            }

            if ($bill->total > 0) {
                $this->post->paid($bill);
                // Money for a home that is not listed yet can still go back, so nobody earns from it before.
                Prepaid::query()->where('bill_id', $bill->id)->whereNull('used_at')->exists() || $this->events->record(new Received($bill->id));
            }

            return 'paid';
        });
    }

    /** The home goes live now, and the first payment waits for the monthly bill. */
    public function account(Bill $bill, Payer $payer): void
    {
        $most = $payer->monthly_limit;

        if ($most === null || $bill->kind !== Kind::Listing) {
            throw ValidationException::withMessages(['order' => 'A monthly bill is not set up for you. Please pay by card, or ask us.']);
        }

        $new = (int) $bill->lines->sum(fn (BillLine $line): int => (int) ($line->full_amount ?? $line->amount));

        if ($payer->open() + $new > $most) {
            throw ValidationException::withMessages(['order' => 'This goes over your limit of '.Bill::money($most).'. Pay for this one by card, or ask us for a higher limit.']);
        }

        $bill->update(['status' => 'account']);
        $this->sell($bill);

        foreach ($bill->lines as $line) {
            // Due from tomorrow, so what is bought on the first day of a month is on the next bill.
            $line->amount > 0 && FeePlan::query()->where('bill_line_id', $line->id)->firstOrFail()->parts()->create(['due_on' => Product::today()->addDay(), 'amount' => $line->amount, 'is_first' => true]);
        }
    }

    private function sell(Bill $bill): void
    {
        $sales = $bill->lines()->with('product')->get();
        Prepaid::query()->where('bill_id', $bill->id)->update(['paid_at' => now()]);
        $sales->each(fn (BillLine $line) => $bill->kind === Kind::Listing ? $this->fees->start($line, $bill) : null);
        $this->events->record(new Paid($bill->id, $bill->kind, $bill->agency_id, $bill->payer->user_id, $bill->user_id, array_values($sales->map(fn (BillLine $line): array => [
            'product' => $line->product_id, 'name' => (string) $line->product?->name, 'subject' => $line->subject_id, 'amount' => $line->amount, 'credits' => Rule::from($line->rule)->credits, 'days' => Rule::from($line->rule)->days, 'early' => Rule::from($line->rule)->campaign === Campaign::PhasedRelease, ...(isset($line->rule['raise']) ? ['raise' => (int) $line->rule['raise'], 'base' => $line->rule['base'] === null ? null : (int) $line->rule['base']] : []),
        ])->all())));
    }

    /** @param int $try the number of the try this is about, so one failure is never counted twice */
    public function fail(int $billId, string $why, int $try): void
    {
        DB::transaction(function () use ($billId, $why, $try): void {
            $bill = Bill::query()->lockForUpdate()->findOrFail($billId);

            if (! in_array($bill->status, Bill::OWED, true) || $bill->tries !== $try) {
                return;
            }

            $days = self::AGAIN[$bill->tries] ?? null;
            $bill->update(['status' => $days === null ? 'late' : 'open', 'tries' => $bill->tries + 1, 'try_at' => $days === null ? null : ($bill->issued_on ?? Product::today())->addDays($days)->setTime(1, 0)->max(now()->addHours(12)), 'problem' => mb_substr($why, 0, 190)]);
            $this->post->failed($bill);
        });
    }

    /** An order nobody paid. */
    public function drop(int $billId): void
    {
        DB::transaction(function () use ($billId): void {
            $bill = Bill::query()->with('lines')->lockForUpdate()->findOrFail($billId);

            if ($bill->status !== 'cart') {
                return;
            }

            $bill->update(['status' => 'cancelled']);
            $this->events->record(new Dropped($bill->kind, array_values($bill->lines->pluck('subject_id')->filter()->all())));
        });
    }

    private function refundExtra(Bill $bill, string $intent): void
    {
        SendRefund::dispatch(null, $intent)->afterCommit();
        $this->audit->record('bill.paid-twice', "bill:{$bill->id}", after: ['number' => $bill->number, 'payment' => $intent]);
    }

    /**
     * @param  array<string, mixed>|null  $intent
     * @return array{id: string, type: string, label: string, mandate: string|null}|null
     */
    private function method(?array $intent): ?array
    {
        $method = $intent['payment_method'] ?? null;

        if (! is_array($method)) {
            return null;
        }

        $type = (string) $method['type'];

        return ['id' => (string) $method['id'], 'type' => $type, 'mandate' => $intent['latest_charge']['payment_method_details'][$type]['mandate'] ?? null, 'label' => match ($type) {
            'card' => ucfirst((string) ($method['card']['brand'] ?? 'Card')).' ending '.($method['card']['last4'] ?? ''),
            'au_becs_debit' => 'Bank account ending '.($method['au_becs_debit']['last4'] ?? ''),
            'payto' => 'PayTo from your bank', default => ucfirst($type),
        }];
    }
}
