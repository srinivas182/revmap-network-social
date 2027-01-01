<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Listings\Contracts\HomesToPublish;
use App\Platform\Events\EventRecorder;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use Closure;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** What an agency or person bought, what is next, and every invoice. */
final class BillingController
{
    public function __construct(private readonly CurrentRole $current) {}

    private const SHOW = ['homes' => [Kind::Listing, Kind::Offers, Kind::Boost, Kind::Featured], 'early' => [Kind::Early], 'subscription' => [Kind::Member, Kind::Stay], 'other' => [Kind::Advert, Kind::Credits, Kind::Referral]];

    public function index(#[CurrentUser] User $user, Request $request, HomesToPublish $homes, Coming $coming): Response
    {
        $show = array_key_exists((string) $request->string('show'), self::SHOW) ? (string) $request->string('show') : 'all';
        $role = $this->current->get();
        $payer = $this->payer($user);
        // Someone who pays for themselves, or who may not see the agency's money, sees their own bills here.
        $isOwn = $role?->paysOwn || $payer->agency_id === null;
        $mine = $isOwn ? [$payer->id] : (Payer::seenBy($user, $role) ?: [$payer->id]);
        $seen = $this->seen($user, $mine);
        $bills = Bill::query()->with(['lines', 'payer', 'refunds'])->where($seen)->whereNotNull('number')->when($show !== 'all', fn (Builder $query) => $query->whereIn('kind', array_column(self::SHOW[$show] ?? [], 'value')))->latest('id')->cursorPaginate(25)->withQueryString();
        $kinds = Bill::query()->where($seen)->whereNotNull('number')->toBase()->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind')->all();
        // What stands on a monthly bill has its own list.
        $parts = FeePart::query()->with('plan')->where('status', 'waiting')->whereHas('plan', fn ($plan) => $plan->whereIn('payer_id', $mine)->whereHas('payer', fn ($one) => $one->whereNull('monthly_limit')))->orderBy('due_on')->limit(50)->get();
        $owed = Bill::query()->toBase()->whereIn('payer_id', $mine)->whereIn('status', Bill::OWED)->selectRaw("coalesce(sum(total), 0) as total, count(*) as count, count(*) filter (where status = 'late') as late")->first();
        $year = Bill::query()->toBase()->whereIn('payer_id', $mine)->where('status', 'paid')->where('paid_at', '>=', now()->subYear())->selectRaw("to_char(paid_at at time zone 'Australia/Melbourne', 'YYYY-MM') as month, sum(total - refunded) as total")->groupBy('month')->pluck('total', 'month');
        $addresses = $homes->addresses(array_values($parts->pluck('plan.listing_id')->all()));

        return Inertia::render('billing/index', [
            'refused' => SettlementAsk::query()->with('bill.lines')->where('status', 'no')->where('decided_at', '>=', now()->subDays(30))->whereHas('bill', fn (Builder $bill) => $bill->whereIn('payer_id', $mine)->where('status', 'cancelled'))->latest('decided_at')->limit(3)->get()->map(fn (SettlementAsk $one): array => ['id' => $one->bill_id, 'lender' => $one->lender, 'words' => $one->bill->words(), 'reason' => $one->reason, 'on' => $one->decided_at?->toDateString()])->all(),
            'coming' => in_array($show, ['all', 'homes'], true) ? $coming->of($mine, $this->agency(), $user->id) : [], 'show' => $show, 'kinds' => ['all' => array_sum($kinds), ...array_map(fn (array $some): int => (int) array_sum(array_intersect_key($kinds, array_flip(array_column($some, 'value')))), self::SHOW)],
            'payer' => $payer->only(['name', 'email', 'abn']), 'method' => $payer->method['label'] ?? null, 'self' => $role?->agencyId !== null && $isOwn, 'monthly' => $payer->monthly_limit === null ? null : ['limit' => $payer->monthly_limit, 'used' => $payer->open(), 'on' => Product::today()->addMonthNoOverflow()->startOfMonth()->toDateString(), 'next' => (int) FeePart::query()->where('status', 'waiting')->where('due_on', '<=', Product::today()->addMonthNoOverflow()->startOfMonth())->whereHas('plan', fn ($plan) => $plan->where('payer_id', $payer->id))->sum('amount')], 'owed' => (int) ($owed->total ?? 0), 'owedCount' => (int) ($owed->count ?? 0), 'late' => (int) ($owed->late ?? 0),
            'months' => array_map(fn (int $ago): array => ['at' => $at = Product::today()->startOfMonth()->subMonths($ago)->format('Y-m'), 'total' => (int) ($year[$at] ?? 0)], range(11, 0)),
            'next' => $parts->map(fn (FeePart $one): array => ['id' => $one->id, 'on' => $one->due_on->toDateString(), 'amount' => $one->amount, 'words' => $one->plan->words, 'home' => $addresses[$one->plan->listing_id] ?? null, 'mayChange' => $one->from_on !== null]),
            'bills' => array_map(fn (Bill $one): array => [...self::card($one), 'payer' => in_array($one->payer_id, $mine, true) ? null : $one->payer->name, 'back' => $one->refunds->where('status', '<>', 'failed')->map(fn (Refund $back): array => ['number' => $back->number, 'amount' => $back->amount])->values()->all()], $bills->items()), 'older' => $bills->nextPageUrl(), 'newer' => $bills->previousPageUrl(),
        ]);
    }

    public function show(#[CurrentUser] User $user, Till $till, Settlement $settlement, int $id): Response
    {
        $bill = $this->look($user, $id);
        $isMine = $this->isMine($user, $bill);
        $pays = in_array($bill->payer_id, Payer::seenBy($user, $this->current->get()), true);

        return Inertia::render('billing/show', [
            'payer' => $pays ? null : $bill->payer->name,
            'bill' => [...self::card($bill), 'gst' => $bill->gst, 'seller' => $bill->seller, 'buyer' => $bill->buyer, 'problem' => $bill->status === 'open' && $bill->tries > 0 ? Post::why($bill->problem) : null, 'tryAt' => $bill->try_at?->toDateString(),
                'lines' => $bill->lines->map(fn (BillLine $one): array => ['id' => $one->id, 'words' => $one->words, 'amount' => $one->amount, 'later' => max(0, (int) $one->full_amount - $one->amount)]),
                'refunds' => $bill->refunds->where('status', '<>', 'failed')->map(fn (Refund $one): array => ['number' => $one->number, 'amount' => $one->amount, 'on' => $one->created_at->toDateString(), 'reason' => $one->reason, 'done' => $one->status === 'done'])->values()],
            'ask' => ($ask = RefundAsk::query()->where('bill_id', $id)->latest('id')->first()) === null ? null : ['status' => $ask->status, 'words' => $ask->words, 'answer' => $ask->answer, 'at' => $ask->created_at->toIso8601String()],
            'mayAsk' => $isMine && $this->mayAsk($bill, $ask), 'settlement' => $settlement->of($bill),
            'mayPay' => $pays && in_array($bill->status, ['open', 'late'], true) && $till->isOpen($user),
        ]);
    }

    /** Someone asks for their money back. A person at SRE answers. */
    public function askBack(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $bill = $this->mine($user, $id);
        $words = $request->validate(['words' => ['required', 'string', 'min:10', 'max:1000']], ['words.required' => 'Tell us what went wrong.', 'words.min' => 'Tell us a little more, so we can decide quickly.'])['words'];

        DB::transaction(function () use ($bill, $user, $words): void {
            Bill::query()->whereKey($bill->id)->lockForUpdate()->first();
            abort_unless($this->mayAsk($bill, RefundAsk::query()->where('bill_id', $bill->id)->latest('id')->first()), 409, 'You have asked already.');
            RefundAsk::query()->create(['bill_id' => $bill->id, 'user_id' => $user->id, 'words' => $words]);
        });

        return back()->with('message', 'Sent. A person at SRE answers you.');
    }

    public function pay(#[CurrentUser] User $user, Checkout $checkout, int $id): HttpResponse
    {
        $bill = $this->mine($user, $id);

        if (! in_array($bill->status, ['open', 'late'], true)) {
            return redirect("/billing/{$id}")->with('message', 'This is paid, or on its way.');
        }

        return Inertia::location($checkout->pay($bill, "/billing/{$id}"));
    }

    /** The person comes back from Stripe. We ask at once, so nobody waits for the news to arrive. */
    public function done(#[CurrentUser] User $user, Request $request, Stripe $stripe, Book $book, EventRecorder $events, int $id): RedirectResponse
    {
        $bill = $this->mine($user, $id);

        if ($bill->status !== 'paid' && $bill->session !== null) {
            rescue(fn (): string => NewsController::look($bill, (string) ($stripe->get('checkout/sessions/'.rawurlencode($bill->session))['payment_intent'] ?? ''), $stripe, $book));
            $bill->refresh();
        }

        $isPaid = $bill->status === 'paid';
        // What was bought is there when the next page opens: the membership, the live home, the credits.
        $isPaid && $events->now(Paid::name(), 'bill', $bill->id);
        // Bought before there is a listing: back to the home of the owner.
        $first = Prepaid::query()->where('bill_id', $bill->id)->whereNull('used_at')->first();
        $words = match (true) {
            ! $isPaid => $bill->status === 'moving' ? 'Thank you. Your bank is sending the money. We tell you when it arrives.' : 'We are waiting for your bank. This page changes by itself.',
            $first !== null => 'Paid. Now choose an agent, and give them the home. Your months start on the day it is listed.',
            $bill->kind === Kind::Listing && $bill->lines->contains(fn (BillLine $line): bool => $line->full_amount !== null) => 'Paid. Your '.($bill->lines->count() === 1 ? 'home goes' : 'homes go').' live in a moment.',
            $bill->kind === Kind::Advert => 'Paid. We check your advert before it shows.', $bill->kind === Kind::Member => 'Paid. Thank you. Your subscription is running.', $bill->kind === Kind::Stay => 'Paid. Thank you. It counts from now.', $bill->kind === Kind::Credits => 'Paid. Your credits are ready.', $bill->kind === Kind::Early => 'Paid. You see homes before everyone else now.', $bill->kind === Kind::Offers => 'Paid. Now open the offers with the last button.', $bill->kind->isForDays() => 'Paid. It starts now, and you see what it does here.', default => 'Thank you, it is paid.',
        };

        $isPaid && ($live = self::live($bill)) !== null && $request->session()->flash('live', $live);

        return redirect(match (true) {
            ! $isPaid => "/billing/{$id}", $first !== null => $first->back, $bill->kind === Kind::Listing && $this->current->get()?->role === Role::Seller => '/sell', $bill->kind === Kind::Listing => '/listings', $bill->kind === Kind::Member => '/subscription', $bill->kind === Kind::Stay => '/host/fees', $bill->kind === Kind::Credits => '/ai-credits', $bill->kind === Kind::Early => '/early/homes', $bill->kind === Kind::Offers => '/offers/setup/'.$bill->lines->first()?->subject_id.'?plan=1', $bill->kind->isForDays() => '/boosts', $bill->kind === Kind::Advert => '/my-adverts', default => "/billing/{$id}",
        })->with('message', isset($live) ? null : $words);
    }

    /**
     * What the window says after a home went live (Wes, 31 December 2026).
     *
     * @return array{id: int, title: string, words: string, link: string}|null null when nothing went live with this bill
     */
    public static function live(Bill $bill): ?array
    {
        $new = $bill->kind === Kind::Listing ? $bill->lines->filter(fn (BillLine $line): bool => $line->full_amount !== null && $line->subject_id !== null) : collect();
        $first = $new->first();

        if ($first === null) {
            return null;
        }

        $address = app(HomesToPublish::class)->addresses([(int) $first->subject_id])[$first->subject_id] ?? 'Your home';
        $isEarly = Rule::from($first->rule)->campaign === Campaign::PhasedRelease;

        return $new->count() === 1
            ? ['id' => $bill->id, 'title' => 'Your listing is live', 'words' => $isEarly ? "{$address}. Agents see it first, then members, then everyone." : "{$address}. Everybody can see it now.", 'link' => "/property/{$first->subject_id}"]
            : ['id' => $bill->id, 'title' => "Your {$new->count()} listings are live", 'words' => 'You see all of them under My listings.', 'link' => '/listings'];
    }

    public function paper(#[CurrentUser] User $user, Request $request, Paper $paper, int $id): HttpResponse
    {
        $bill = $this->look($user, $id);
        abort_if($bill->number === null, 404);

        return $paper->bill($bill, $request->filled('refund') ? (string) $request->string('refund')->limit(30, '') : null);
    }

    public function details(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email:rfc,filter', 'max:200'], 'abn' => ['nullable', 'string', 'regex:/^[0-9 ]{11,14}$/']], ['abn.regex' => 'An ABN has 11 numbers.']);
        $abn = preg_replace('/\D/', '', (string) ($input['abn'] ?? '')) ?: null;

        if ($abn !== null && strlen($abn) !== 11) {
            throw ValidationException::withMessages(['abn' => 'An ABN has 11 numbers.']);
        }

        $this->payer($user)->update(['name' => $input['name'], 'email' => $input['email'], 'abn' => $abn]);

        return back()->with('message', 'Saved. New invoices use these details.');
    }

    public function forget(#[CurrentUser] User $user, Stripe $stripe): RedirectResponse
    {
        $payer = $this->payer($user);
        $method = $payer->method;
        $payer->update(['method' => null]);
        // It also ends the agreement at the bank.
        $method === null || rescue(fn () => $stripe->post("payment_methods/{$method['id']}/detach", [], "forget-{$method['id']}"));

        return back()->with('message', 'Removed. We email you an invoice when something is due.');
    }

    /** @return array<string, mixed> */
    public static function card(Bill $bill): array
    {
        return ['id' => $bill->id, 'number' => $bill->number, 'words' => $bill->words(), 'status' => $bill->status, 'total' => $bill->total, 'refunded' => $bill->refunded, 'on' => $bill->issued_on?->toDateString(), 'due' => $bill->due_on?->toDateString(), 'paidWith' => $bill->paid_with];
    }

    /** Who pays on this page: the agency, for people who may see its money. Everyone else pays for themselves. */
    private function payer(User $user): Payer
    {
        $role = $this->current->get();

        return Payer::for($user, $role?->can(Permission::Billing) ? $role : null);
    }

    /** The agency of an agent, who may read what it pays for their homes. */
    private function agency(): ?int
    {
        $role = $this->current->get();

        return $role?->agencyId !== null && in_array($role->role, [Role::Agent, Role::PropertyManager], true) ? $role->agencyId : null;
    }

    /**
     * An agent also sees the invoices of their own homes that the agency pays, to look at and not to pay.
     *
     * @param  list<int>  $mine  payers
     * @return Closure(Builder<Bill>): Builder<Bill>
     */
    private function seen(User $user, array $mine): Closure
    {
        $agency = $this->agency();

        return fn (Builder $any): Builder => $any->whereIn('payer_id', $mine)->when($agency !== null, fn (Builder $query) => $query->orWhere(fn (Builder $own) => $own->where('kind', Kind::Listing)
            ->whereIn('payer_id', Payer::query()->where('agency_id', $agency)->select('id'))->whereHas('lines', fn (Builder $line) => $line->whereIn('subject_id', DB::table('listings')->where('agent_id', $user->id)->select('id')))));
    }

    private function look(User $user, int $id): Bill
    {
        return Bill::query()->with(['lines', 'refunds', 'payer'])->where($this->seen($user, []))->find($id) ?? $this->mine($user, $id);
    }

    private function isMine(User $user, Bill $bill): bool
    {
        return $bill->user_id === $user->id || in_array($bill->payer_id, Payer::seenBy($user, $this->current->get()), true);
    }

    private function mine(User $user, int $id): Bill
    {
        $role = $this->current->get();

        // Whoever bought something opens that bill, also when the agency pays and they do not see its other bills.
        return Bill::query()->with(['lines', 'refunds', 'payer'])->where(fn (Builder $any) => $any->whereIn('payer_id', Payer::seenBy($user, $role))
            ->when($role?->agencyId !== null && $role->can(Permission::Publish), fn (Builder $query) => $query->orWhere(fn (Builder $own) => $own->where('user_id', $user->id)->where('agency_id', $role?->agencyId))))->findOrFail($id);
    }

    private function mayAsk(Bill $bill, ?RefundAsk $last): bool
    {
        return $bill->status === 'paid' && $bill->intent !== null && $bill->total > $bill->refunded && $last?->status !== 'waiting' && ($last === null || $last->created_at->lt(now()->subDays(30)));
    }
}
