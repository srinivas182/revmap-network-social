<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Billing\Contracts\Receipt;
use App\Modules\Billing\Contracts\Receipts;
use App\Platform\Support\Cents;
use Carbon\CarbonImmutable;

final class Journal implements Receipts
{
    public function find(int $billId): ?Receipt
    {
        $bill = Bill::query()->with(['lines.product', 'payer'])->whereKey($billId)->whereNotNull('paid_at')->first();

        return $bill === null ? null : $this->read($bill);
    }

    public function between(CarbonImmutable $from, CarbonImmutable $to, string $kind, int $most = 500): array
    {
        return array_values(Bill::query()->with(['lines.product', 'payer'])->where(['status' => 'paid', 'kind' => $kind])->where('total', '>', 0)->whereBetween('paid_at', [$from, $to])->orderByDesc('paid_at')->limit($most)->get()->reverse()->map($this->read(...))->all());
    }

    public function numbers(array $billIds): array
    {
        return Bill::query()->whereKey($billIds)->whereNotNull('number')->pluck('number', 'id')->map(strval(...))->all();
    }

    public function forHome(int $listingId): int
    {
        // An owner can take a paid package to another agent. The money goes with it.
        $came = array_map(intval(...), FeePlan::query()->where('listing_id', $listingId)->pluck('bill_line_id')->all());
        $gone = array_map(intval(...), BillLine::query()->where('subject_id', $listingId)->whereIn('id', FeePlan::query()->select('bill_line_id')->where('listing_id', '<>', $listingId))->pluck('id')->all());

        return (int) Bill::query()->with(['lines.product', 'payer'])->whereIn('kind', [Kind::Listing->value, Kind::Boost->value, Kind::Featured->value])->whereNotNull('paid_at')->where('total', '>', 0)->whereHas('lines', fn ($line) => $line->where(fn ($any) => $any->where('subject_id', $listingId)->whereNotIn('id', $gone)->orWhereIn('id', $came)))->get()->map($this->read(...))->sum(function (Receipt $one) use ($listingId, $came, $gone): int {
            $mine = collect($one->lines)->filter(fn (array $line): bool => in_array($line['id'], $came, true) || ($line['subject'] === $listingId && ! in_array($line['id'], $gone, true)));
            $net = (int) $mine->sum('net');

            return $one->total === 0 ? 0 : $net - (int) $mine->sum('back') - intdiv(max(0, $one->back - array_sum(array_column($one->lines, 'back'))) * $net, $one->total);
        });
    }

    public function notPaidYet(array $listingIds): array
    {
        return FeePart::query()->with('plan')->where('is_first', true)->where('amount', '>', 0)->whereHas('plan', fn ($plan) => $plan->whereIn('listing_id', $listingIds))
            ->where(fn ($any) => $any->where('status', 'waiting')->orWhere(fn ($billed) => $billed->where('status', 'billed')->whereIn('bill_id', Bill::query()->select('id')->whereIn('status', Bill::OWED))))
            ->get()->mapWithKeys(fn (FeePart $one): array => [$one->plan->listing_id => BillLine::query()->whereKey($one->plan->bill_line_id)->value('words') ?? ''])->all();
    }

    public function firstPaid(int $payerId, string $kind): ?CarbonImmutable
    {
        return Bill::query()->where(['payer_id' => $payerId, 'kind' => $kind, 'status' => 'paid'])->where('total', '>', 0)->orderBy('paid_at')->first()?->paid_at;
    }

    public function payments(array $lineIds): array
    {
        return BillLine::query()->with('bill')->whereKey($lineIds)->get()->mapWithKeys(fn (BillLine $one): array => [$one->id => match ($one->bill->kind) {
            Kind::Listing => match (true) {
                str_contains($one->words, '(first payment)') => 'First payment', str_contains($one->words, 'up from Basic') => 'Upgrade from Basic',
                str_contains($one->words, 'the difference, because') => 'Difference, as the price went up', str_contains($one->words, 'the rest') => 'Last payment', default => 'Full payment',
            },
            Kind::Boost => 'Raise of the SNB', default => $one->bill->kind->label(),
        }])->all();
    }

    private function read(Bill $bill): Receipt
    {
        $net = Cents::divide($bill->total - $bill->gst, $bill->lines->pluck('amount', 'id')->all());
        $gross = Cents::divide($bill->total, $bill->lines->pluck('amount', 'id')->all());
        $plans = $bill->kind === Kind::Listing ? FeePlan::query()->whereIn('listing_id', $bill->lines->pluck('subject_id'))->orWhereHas('parts', fn ($part) => $part->where('bill_id', $bill->id))->orderBy('id')->get() : collect();
        $first = $bill->user_id ?? Bill::query()->whereHas('lines', fn ($line) => $line->whereIn('id', $plans->pluck('bill_line_id')))->value('user_id');
        $lines = Refund::query()->where('bill_id', $bill->id)->where('status', '<>', 'failed')->whereNotNull('bill_line_id')->selectRaw('bill_line_id, sum(amount - gst) as total')->groupBy('bill_line_id')->pluck('total', 'bill_line_id');
        $gst = (int) Refund::query()->where('bill_id', $bill->id)->where('status', '<>', 'failed')->sum('gst');

        return new Receipt($bill->id, (string) $bill->number, $bill->kind->value, $bill->payer->name, $bill->payer_id, $first ?? $bill->payer->user_id, $bill->payer->agency_id, $bill->total - $bill->gst, min($bill->total - $bill->gst, $bill->refunded - $gst), $bill->problem === 'disputed',
            array_values($bill->lines->map(function (BillLine $line) use ($bill, $net, $gross, $plans, $lines): array {
                // A later payment has the same parts as the package it belongs to.
                $rule = $line->rule === [] ? ($plans->where('listing_id', $line->subject_id)->where('product_id', $line->product_id)->last() ?? $plans->where('product_id', $line->product_id)->last())->rule ?? [] : $line->rule;

                $read = Rule::from($rule);
                $rest = $bill->kind === Kind::Listing && $read->byRate() ? $net[$line->id] - $read->open($net[$line->id]) : 0;

                // A boost raises the bonus of a home, so it is divided like the package of that home.
                $split = $read->split ?? ($bill->kind === Kind::Boost ? Rule::from(FeePlan::query()->where('listing_id', $line->subject_id)->latest('id')->first()->rule ?? [])->split : null);

                return ['id' => $line->id, 'fee' => (int) ($rule['fee'] ?? 0), 'split' => $split, 'product' => (string) $line->product?->name, 'subject' => $line->subject_id, 'net' => $net[$line->id], 'gross' => $gross[$line->id], 'social' => $bill->kind === Kind::Boost ? 10_000 : (isset($rule['social']) ? (int) $rule['social'] : null), 'rest' => $rest, 'back' => (int) ($lines[$line->id] ?? 0)];
            })->all()), $bill->paid_at ?? $bill->created_at);
    }
}
