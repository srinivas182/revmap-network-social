<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pay at settlement (Wes, 30 December 2026). A lender pays SRE now. The agent or seller applies there directly, and pays
 * the lender when the home settles. SRE gives no credit and sees no bank details: it hears yes or no.
 */
final readonly class Settlement
{
    /** Marks an invoice that a lender paid, so a refund goes to the lender and not to a card. */
    public const MARK = 'lender:';

    public function __construct(private Features $features, private Settings $settings, private Book $book, private Refunds $refunds, private Notifier $notifier, private Audit $audit) {}

    public function isOpen(?User $user): bool
    {
        return $this->features->enabled('billing.settlement', $user) && filled($this->settings->get('billing.lender-link'));
    }

    /** @return array{name: string}|null for the pages where people pay */
    public function choice(?User $user): ?array
    {
        return $this->isOpen($user) ? ['name' => $this->name()] : null;
    }

    public function name(): string
    {
        return (string) $this->settings->get('billing.lender-name');
    }

    /** @return string the page with the next step */
    public function ask(Bill $bill, User $user): string
    {
        $bill->update(['status' => 'lender']);
        SettlementAsk::query()->create(['bill_id' => $bill->id, 'user_id' => $user->id, 'lender' => $this->name()]);

        return url("/billing/{$bill->id}");
    }

    /** @return array{lender: string, link: string|null, status: string, reason: string|null}|null */
    public function of(Bill $bill): ?array
    {
        $ask = SettlementAsk::query()->where('bill_id', $bill->id)->first();

        return $ask === null ? null : ['lender' => $ask->lender, 'link' => $ask->status === 'asked' ? $this->link($bill) : null, 'status' => $ask->status, 'reason' => $ask->reason];
    }

    /** The lender paid SRE. From here on it is an invoice like any other. */
    public function yes(SettlementAsk $ask, string $reference, User $by): void
    {
        DB::transaction(function () use ($ask, $reference, $by): void {
            $ask = $this->open($ask->id);
            $ask->update(['status' => 'yes', 'reference' => $reference, 'decided_by' => $by->id, 'decided_at' => now()]);
            $this->book->settle($ask->bill_id, ['id' => self::MARK.$ask->id, 'amount_received' => $ask->bill->total, 'currency' => 'aud']);
            $ask->bill()->update(['paid_with' => mb_substr("{$ask->lender}, at settlement", 0, 60)]);
            $this->audit->record('settlement.yes', "bill:{$ask->bill_id}", after: ['lender' => $ask->lender, 'reference' => $reference, 'amount' => Bill::money($ask->bill->total)]);
        });
    }

    public function no(SettlementAsk $ask, string $reason, ?User $by): void
    {
        DB::transaction(function () use ($ask, $reason, $by): void {
            $ask = $this->open($ask->id);
            $ask->update(['status' => 'no', 'reason' => $reason, 'decided_by' => $by?->id, 'decided_at' => now()]);
            // Back to an order that nobody paid. The home waits as before, and a card still works.
            $ask->bill()->update(['status' => 'cart']);
            $this->book->drop($ask->bill_id);
            $this->audit->record('settlement.no', "bill:{$ask->bill_id}", after: ['lender' => $ask->lender], reason: $reason);
            $title = 'Pay at settlement was not possible';
            $words = "{$ask->lender} did not say yes for {$ask->bill->words()}. You can pay by card instead.";
            $ask->user === null || $this->notifier->tell($ask->user, new Alert(AlertKind::Work, "settlement.{$ask->id}.no", $title, $words, "/billing/{$ask->bill_id}", new Letter($title, $title, $ask->user->firstName(), [$words, $reason, 'Nothing was paid, and nothing is owed.'], button: 'See the order', link: url("/billing/{$ask->bill_id}"), key: 'billing.bill')));
        });
    }

    /** The person took another way to pay. */
    public function gone(int $billId): void
    {
        SettlementAsk::query()->where(['bill_id' => $billId, 'status' => 'asked'])->update(['status' => 'gone', 'decided_at' => now()]);
    }

    /** SRE sent money for unused days, or a refund, to the lender. */
    public function sent(Refund $refund, User $by): void
    {
        abort_unless($refund->status === 'waiting' && str_starts_with((string) $refund->bill->intent, self::MARK), 409, 'This is done already.');
        $this->refunds->done($refund, 'succeeded', null);
        $this->audit->record('settlement.back', "bill:{$refund->bill_id}", after: ['refund' => $refund->number, 'amount' => Bill::money($refund->amount), 'by' => $by->id]);
    }

    /**
     * What a person at SRE has to do.
     *
     * @return array{asks: list<array{id: int, bill: int, lender: string, who: string, words: string, total: int, at: string}>, back: list<array{id: int, number: string, lender: string, words: string, amount: int, reason: string}>}
     */
    public function work(): array
    {
        return [
            'asks' => array_values(SettlementAsk::query()->with(['bill.lines', 'bill.payer'])->where('status', 'asked')->orderBy('id')->limit(100)->get()->map(fn (SettlementAsk $one): array => ['id' => $one->id, 'bill' => $one->bill_id, 'lender' => $one->lender, 'who' => $one->bill->payer->name, 'words' => $one->bill->words(), 'total' => $one->bill->total, 'at' => $one->created_at->toIso8601String()])->all()),
            'back' => array_values(Refund::query()->with('bill.lines')->where('status', 'waiting')->whereIn('bill_id', SettlementAsk::query()->select('bill_id')->where('status', 'yes'))->orderBy('id')->limit(100)->get()->map(fn (Refund $one): array => ['id' => $one->id, 'number' => $one->number ?? '', 'lender' => (string) $one->bill->paid_with, 'words' => $one->bill->words(), 'amount' => $one->amount, 'reason' => $one->reason])->all()),
        ];
    }

    /** The person applies there. Only the number of the order and the sum go along, never who they are. */
    private function link(Bill $bill): string
    {
        $link = (string) $this->settings->get('billing.lender-link');

        return $link.(str_contains($link, '?') ? '&' : '?').http_build_query(['order' => "SRE-{$bill->id}", 'amount' => number_format($bill->total / 100, 2, '.', '')]);
    }

    private function open(int $id): SettlementAsk
    {
        return SettlementAsk::query()->with(['bill.lines', 'user'])->where('status', 'asked')->lockForUpdate()->find($id) ?? throw ValidationException::withMessages(['reference' => 'This was answered already.']);
    }
}
