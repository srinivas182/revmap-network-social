<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Models\User;
use App\Modules\Ledger\Contracts\Account;
use App\Platform\Roles\StaffArea;
use App\Platform\Support\Sheet;
use App\Platform\Work\SecondPerson;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin: the books, and what the accountant needs. */
final class AdminLedgerController
{
    public function index(Request $request): Response
    {
        $period = Period::read((string) $request->string('period')) ?? Period::month();
        $all = DB::table('ledger_lines')->join('ledger_postings', 'ledger_postings.id', '=', 'posting_id');
        $sum = fn (string $where, CarbonImmutable $at) => $all->clone()->where('at', $where, $at)->selectRaw('account, sum(cents) as cents')->groupBy('account')->pluck('cents', 'account');
        [$open, $close] = [$sum('<', $period->from), $sum('<', $period->to)];
        $topic = mb_substr(trim((string) $request->string('topic')), 0, 60);
        $user = User::query()->where('email', Str::lower(trim((string) $request->string('member'))))->first();
        $page = Posting::query()->with('lines')->where('at', '>=', $period->from)->where('at', '<', $period->to)->when($topic !== '', fn ($query) => $query->where('topic', $topic))->when($request->filled('member'), fn ($query) => $query->whereHas('lines', fn ($line) => $line->where('user_id', $user->id ?? 0)))->orderByDesc('id')->paginate(30)->withQueryString();
        $names = $this->names(collect($page->items())->flatMap(fn (Posting $one): array => $one->lines->pluck('user_id')->push($one->by)->all())->all());
        $months = array_map(fn (int $ago): Period => Period::month(CarbonImmutable::now(Period::ZONE)->startOfMonth()->subMonths($ago)), range(0, 11));

        return Inertia::render('ledger/admin', [
            'period' => $period->key, 'label' => $period->label, 'periods' => [...array_map(fn (Period $one): array => ['value' => $one->key, 'label' => $one->label], $months), ['value' => Period::year()->key, 'label' => Period::year()->label], ['value' => $last = (string) ((int) Period::year()->key - 1), 'label' => Period::read($last)?->label]],
            'accounts' => array_map(fn (Account $one): array => ['key' => $one->value, 'label' => $one->label(), 'open' => (int) ($open[$one->value] ?? 0), 'close' => (int) ($close[$one->value] ?? 0), 'owed' => $one->isOwed()], Account::cases()),
            'proof' => Cache::get('ledger.proof'), 'member' => (string) $request->string('member'), 'topic' => $topic,
            'trend' => array_map(fn (Period $one): array => ['at' => $one->key, 'owed' => (int) $all->clone()->where('at', '<', $one->to)->whereIn('account', array_column(array_filter(Account::cases(), fn (Account $account): bool => $account->isOwed()), 'value'))->sum('cents')], array_reverse(array_slice($months, 0, 6))),
            'postings' => array_map(fn (Posting $one): array => ['id' => $one->id, 'number' => $one->number(), 'at' => $one->at->toIso8601String(), 'topic' => $one->topic, 'title' => Posting::CODES[$one->code] ?? $one->code, 'words' => $one->words, 'by' => $one->by === null ? null : ($names[$one->by] ?? 'Someone who left'), 'lines' => $one->lines->map(fn (Line $line): array => ['account' => $line->account->label(), 'name' => $line->user_id === null ? null : ($names[$line->user_id] ?? "Closed account {$line->user_id}"), 'cents' => $line->cents])], $page->items()),
            'older' => $page->nextPageUrl(), 'newer' => $page->previousPageUrl(),
        ]);
    }

    public function correct(#[CurrentUser] User $user, Request $request, Correct $correct, SecondPerson $second): RedirectResponse
    {
        $input = $request->validate(['email' => ['required', 'email', Rule::exists('users', 'email')], 'amount' => ['required', 'numeric', 'decimal:0,2', 'not_in:0', 'between:-10000,10000'], 'reason' => ['required', 'string', 'min:5', 'max:250']], ['email.exists' => 'No member has this email.', 'amount.not_in' => 'Type an amount.', 'amount.between' => 'At most $10,000 at a time.']);
        $member = User::query()->where('email', $input['email'])->firstOrFail();

        if ($member->id === $user->id) {
            throw ValidationException::withMessages(['email' => 'This is your own wallet. Another person must do it.']);
        }

        $cents = (int) round((float) $input['amount'] * 100);
        $data = ['id' => (string) Str::ulid(), 'user' => $member->id, 'cents' => $cents, 'reason' => $input['reason']];

        if ($second->isNeeded($user, StaffArea::Money)) {
            $second->ask($user, StaffArea::Money, 'ledger.correct', $data, ($cents > 0 ? 'Give ' : 'Take ').'$'.number_format(abs($cents) / 100, 2).($cents > 0 ? ' to ' : ' from ').$member->name, 'A correction in the ledger. The member reads the reason.', $input['reason']);

            return back()->with('message', 'Another person must agree. It is in their list.');
        }

        return back()->with('message', $correct->apply($data, $user));
    }

    /** Every line of the period, for the accountant. */
    public function table(Request $request): StreamedResponse
    {
        $period = Period::read((string) $request->string('period')) ?? abort(404);
        $rows = function () use ($period): iterable {
            foreach (Line::query()->with('posting')->whereHas('posting', fn ($posting) => $posting->where('at', '>=', $period->from)->where('at', '<', $period->to))->lazyById(1000) as $one) {
                yield [$one->posting->at->setTimezone(Period::ZONE)->toDateTimeString(), $one->posting->number(), Posting::CODES[$one->posting->code] ?? $one->posting->code, $one->account->label(), $one->user_id, $one->cents / 100, $one->posting->topic, $one->words ?? $one->posting->words];
            }
        };

        return Sheet::download("sre-ledger-{$period->key}.csv", ['Date', 'Number', 'What', 'Account', 'Member number', 'Amount', 'About', 'Words'], $rows());
    }

    /** What SRE owes each member at the end of the period. */
    public function owed(Request $request): StreamedResponse
    {
        $period = Period::read((string) $request->string('period')) ?? abort(404);
        $sums = DB::table('ledger_lines')->join('ledger_postings', 'ledger_postings.id', '=', 'posting_id')->whereNotNull('user_id')->where('at', '<', $period->to)->groupBy('user_id')->orderBy('user_id')
            ->selectRaw("user_id, coalesce(sum(cents) filter (where account = 'ready'), 0) as ready, coalesce(sum(cents) filter (where account = 'check'), 0) as held, coalesce(sum(cents) filter (where account = 'pending'), 0) as pending, coalesce(sum(cents) filter (where account = 'paid'), 0) as paid")->get();
        $people = User::query()->whereKey($sums->pluck('user_id'))->get(['id', 'name', 'email'])->keyBy('id');

        return Sheet::download("sre-owed-{$period->key}.csv", ['Member number', 'Name', 'Email', 'Available', 'Being checked', 'Pending', 'Paid out'], $sums->map(fn (stdClass $one): array => [(int) $one->user_id, $people[$one->user_id]->name ?? 'Closed account', $people[$one->user_id]->email ?? '', $one->ready / 100, $one->held / 100, $one->pending / 100, $one->paid / 100]));
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return array<int, string>
     */
    private function names(array $ids): array
    {
        return User::query()->whereKey(array_unique(array_filter($ids)))->pluck('name', 'id')->all();
    }
}
