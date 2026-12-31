<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Illuminate\Console\Command;

final class RunBilling extends Command
{
    protected $signature = 'billing:run';

    protected $description = 'Write the invoices that are due today, take them, and notice what is overdue';

    public function handle(Book $book, Post $post, Invoices $invoices, Stripe $stripe): int
    {
        $today = Product::today();

        foreach (FeePlan::query()->whereHas('parts', fn ($part) => $part->where('status', 'waiting')->where('due_on', '<=', $today))->distinct()->pluck('payer_id') as $payer) {
            rescue(fn () => $invoices->write((int) $payer));
        }

        // Someone opened the payment page and left. We go on trying their saved card. A referral fee is never taken by itself.
        Bill::query()->where('status', 'open')->where('kind', '<>', Kind::Referral->value)->whereNull('try_at')->where('tries', '<', 5)->where('updated_at', '<', now()->subMinutes(40))->whereHas('payer', fn ($payer) => $payer->whereNotNull('method'))->update(['try_at' => now()]);
        $stripe->isReady() && Bill::query()->where('status', 'open')->where('try_at', '<=', now())->pluck('id')->each(fn (int $id) => Charge::dispatch($id));

        Bill::query()->with(['payer', 'lines'])->where('status', 'open')->whereNull('try_at')->where('due_on', '<', $today)->where(fn ($any) => $any->where('kind', Kind::Referral->value)->orWhereHas('payer', fn ($payer) => $payer->whereNull('method')))->each(function (Bill $bill) use ($post): void {
            $bill->update(['status' => 'late']);
            $post->late($bill);
        });

        $this->lookAtOpen($stripe, $book);

        $this->remind($post);

        return self::SUCCESS;
    }

    /**
     * Stripe tells us when someone paid. This is for the day that its message is lost: we ask, and an order that was
     * paid is never thrown away.
     */
    private function lookAtOpen(Stripe $stripe, Book $book): void
    {
        foreach (Bill::query()->whereIn('status', ['cart', 'open', 'late'])->whereNotNull('session')->where('updated_at', '<', now()->subMinutes(5))->where('updated_at', '>', now()->subDays(3))->oldest('id')->limit(100)->get() as $bill) {
            $page = $stripe->isReady() ? rescue(fn (): array => $stripe->get('checkout/sessions/'.rawurlencode((string) $bill->session))) : null;
            $payment = (string) ($page['payment_intent'] ?? '');
            $payment === '' || rescue(fn (): string => NewsController::look($bill, $payment, $stripe, $book));

            if ($bill->refresh()->status === 'cart' && ($page['status'] ?? null) === 'expired') {
                $book->drop($bill->id);
            }
        }

        // Nobody opened a page for these, or nobody could be asked for three days.
        Bill::query()->where('status', 'cart')->where(fn ($old) => $old->where(fn ($none) => $none->whereNull('session')->where('updated_at', '<', now()->subHours(3)))->orWhere('updated_at', '<', now()->subDays(3)))->pluck('id')->each(fn (int $id) => $book->drop($id));
    }

    /** Nobody is surprised by money that leaves their account: three days before, we say how much and for what. */
    private function remind(Post $post): void
    {
        $today = Product::today();

        foreach (Payer::query()->where(fn ($any) => $any->whereNotNull('method')->orWhereNotNull('monthly_limit'))->whereIn('id', FeePlan::query()->select('payer_id')->whereHas('parts', fn ($part) => $part->where('status', 'waiting')->whereNull('told_at')->where('due_on', '<=', $today->addDays(3))))->get() as $payer) {
            $next = $today->addMonthNoOverflow()->startOfMonth();

            if ($payer->monthly_limit !== null && $today->addDays(3)->lt($next)) {
                continue;
            }

            $parts = FeePart::query()->with('plan')->where('status', 'waiting')->whereNull('told_at')->where('due_on', '>', $today)->where('due_on', '<=', $today->addDays(3))->whereHas('plan', fn ($plan) => $plan->where('payer_id', $payer->id))->orderBy('due_on')->get();
            $all = $payer->monthly_limit === null ? $parts : FeePart::query()->with('plan')->where('status', 'waiting')->where('due_on', '<=', $next)->whereHas('plan', fn ($plan) => $plan->where('payer_id', $payer->id))->get();

            if ($all->isEmpty()) {
                continue;
            }

            FeePart::query()->whereKey([...$parts->modelKeys(), ...$all->modelKeys()])->update(['told_at' => now()]);
            $post->soon($payer, (int) $all->sum('amount'), $payer->monthly_limit === null ? ($parts->first()->due_on ?? $next) : $next, array_values(array_unique($all->map(fn (FeePart $one): string => $one->plan->words)->all())));
        }
    }
}
