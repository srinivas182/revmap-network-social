<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Models\User;
use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Ledger\Contracts\Reason;
use App\Modules\Payouts\Contracts\BankDetails;
use App\Modules\Sharing\Contracts\Brought;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Features\Features;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** What a member earned, what waits, and how it works. */
final class MyRewardsController
{
    public function __construct(private readonly ShareTrail $trail) {}

    /** The member does not agree with a no. A person at SRE looks again. */
    public function again(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $words = $request->validate(['words' => ['required', 'string', 'min:10', 'max:500']], ['words.min' => 'Tell us a little more.'])['words'];
        $reward = Reward::query()->where('user_id', $user->id)->findOrFail($id);
        abort_unless($reward->mayAsk(), 409, 'You can ask once, within 30 days.');
        $reward->update(['asked_words' => $words, 'asked_at' => now()]);

        return back()->with('message', 'Thank you. A person looks at it again, and you hear from us.');
    }

    private const DID = ['asked' => 'asked the agent', 'booked' => 'booked a visit', 'came' => 'came to see it', 'offered' => 'made an offer', 'contract' => 'asked for the contract', 'bought' => 'bought the home'];

    /**
     * Homes this member shared where someone did more than look, while the bonus is not divided yet.
     * Nothing here is promised: it says how far the home is, and who earns the bonus.
     *
     * @return list<array{id: int, about: string, state: string, words: string, on: string|null, steps: list<string>}>
     */
    private function coming(User $user): array
    {
        $shared = $this->trail->homes($user->id, 100);
        $pots = $shared === [] ? collect() : Reward::query()->with('source.rule')->where('who', Who::Sharer->value)->whereNull('user_id')->whereNull('parent_id')->whereIn('status', ['waiting', 'check'])->whereHas('source', fn ($source) => $source->where('kind', 'listing')->whereIn('subject_id', $shared))->latest('id')->limit(30)->get();
        $all = [];

        foreach ($pots->unique('source.subject_id') as $pot) {
            $home = (int) $pot->source->subject_id;
            $mine = array_filter($this->trail->forHome($home), fn (Brought $one): bool => $one->step !== 'opened' && in_array($user->id, array_column($one->shares, 'user'), true));

            if ($mine === []) {
                continue;
            }

            $terms = $pot->source->read();
            $buyer = $terms->credit === 'buyer';
            $over = $terms->release === 'closed' ? 'when the home is sold, taken off for good, or after 12 months' : 'when the home is sold';
            $bought = array_filter($mine, fn (Brought $one): bool => $one->step === 'bought') !== [];
            [$state, $words] = match (true) {
                $pot->status === 'check' && $terms->empty === 'hold' && ! $buyer => ['SRE looks at it', 'A person at SRE looks at who shared this home.'],
                $pot->status === 'check' => ['SRE looks at it', 'The home is sold, and nobody is marked as the buyer. SRE asks the agent who bought it.'],
                $pot->ready_on === null && $terms->credit === 'top' => ['Waits for the sale', "The bonus is divided {$over}, among the best {$terms->top} people who shared, by points."],
                $pot->ready_on === null => ['Waits for the sale', $buyer ? 'When the home is sold to someone you brought, the bonus is yours.' : 'When the home is sold, the bonus is divided among everyone who brought people.'],
                $pot->ready_on->isFuture() && $terms->credit === 'top' => ['Package over', "The bonus is divided after the waiting days, among the best {$terms->top} people who shared, by points."],
                $pot->ready_on->isFuture() => ['Sold', 'The bonus is divided after the waiting days. '.($buyer && ! $bought ? 'It goes to who brought the buyer. Nobody you brought is marked as the buyer now.' : 'Then your part stands here.')],
                default => [$terms->release === 'closed' ? 'Package over' : 'Sold', 'The bonus is being divided now. Look again in a few minutes.'],
            };
            $all[] = ['id' => $home, 'about' => Str::after($pot->source->about, ', '), 'state' => $state, 'words' => $words, 'on' => $pot->status === 'waiting' && $pot->ready_on?->isFuture() ? $pot->ready_on->toIso8601String() : null, 'steps' => $this->did($mine)];
        }

        // An agency that pays once a month: the bonus is worked out from what was paid, so the member must know why nothing is here.
        foreach (app(Receipts::class)->notPaidYet(array_values(array_diff($shared, array_column($all, 'id')))) as $home => $words) {
            $steps = array_filter($this->trail->forHome($home), fn (Brought $one): bool => $one->step !== 'opened' && in_array($user->id, array_column($one->shares, 'user'), true));
            $steps === [] || $all[] = ['id' => $home, 'about' => Str::after($words, ': '), 'state' => 'Waits for the agency', 'words' => 'The agency pays this package with its monthly bill. The bonus is worked out when that bill is paid.', 'on' => null, 'steps' => $this->did($steps)];
        }

        return $all;
    }

    /**
     * @param  array<int, Brought>  $steps
     * @return list<string>
     */
    private function did(array $steps): array
    {
        $counts = array_count_values(array_map(fn (Brought $one): string => $one->step, $steps));

        return array_map(fn (string $step, int $many): string => ($many === 1 ? '1 person you brought ' : "{$many} people you brought ").(self::DID[$step] ?? $step), array_keys($counts), array_values($counts));
    }

    public function __invoke(#[CurrentUser] User $user, BankDetails $bank, Features $features): Response
    {
        $mine = fn () => Reward::query()->where('user_id', $user->id);
        $sum = $mine()->toBase()->selectRaw('status, sum(amount - back) as money, count(*) as total')->groupBy('status')->get()->keyBy('status');
        $start = CarbonImmutable::now('Australia/Melbourne')->startOfMonth()->subMonths(5);
        $months = $mine()->toBase()->where('status', 'ready')->where('ready_at', '>=', $start)->selectRaw("to_char(ready_at at time zone 'Australia/Melbourne', 'YYYY-MM') as month, sum(amount - back) as money")->groupBy('month')->pluck('money', 'month');

        $rewards = $mine()->with('source.rewards')->orderByDesc('id')->limit(100)->get();
        $numbers = $rewards->isEmpty() ? [] : app(Receipts::class)->numbers(array_values($rewards->map(fn (Reward $one): int => $one->source->bill_id)->unique()->all()));

        return Inertia::render('rewards/mine', [
            'sums' => array_map(fn (string $key): array => ['key' => $key, 'label' => Reward::STATES[$key], 'money' => (int) ($sum[$key]->money ?? 0), 'total' => (int) ($sum[$key]->total ?? 0)], ['ready', 'waiting', 'check']),
            'months' => array_map(fn (int $ahead): array => ['at' => $at = $start->addMonths($ahead)->format('Y-m'), 'money' => (int) ($months[$at] ?? 0)], range(0, 5)),
            'rewards' => $rewards->map(fn (Reward $one): array => [
                'id' => $one->id, 'title' => $one->who === Who::Sharer ? 'You shared this home' : ($one->who === Who::Introducer ? rtrim($one->why[0] ?? 'You introduced someone', '.') : 'Someone you introduced brought a customer'), 'about' => ($one->who === Who::Sharer ? $one->source->about : Str::before($one->source->about, ', ')).($one->who === Who::Sharer || $one->rest === null ? '' : ($one->rest === 0 ? ', for the listing' : ', for the days on the market')).', paid '.$one->source->paid_at->setTimezone('Australia/Melbourne')->format('j M'), 'left' => $one->left(), 'back' => $one->back, 'status' => $one->status, 'label' => Reward::STATES[$one->status],
                'purpose' => (new Reason($one->who === Who::Sharer ? Reason::MARKETING : Reason::INTRODUCTION, $one->who->level(), ($pot = $one->pot()) === 0 ? 0 : (int) round($one->amount * 10000 / $pot), $pot, $numbers[$one->source->bill_id] ?? '', $one->amount))->words(), 'mayAsk' => $one->mayAsk(), 'asked' => $one->asked_at !== null && $one->asked_done_at === null, 'why' => $one->why, 'pot' => $one->pot(), 'withGst' => $one->source->withGst(), 'whole' => $one->amount, 'reason' => $one->status === 'cancelled' ? $one->reason : null, 'paidAt' => $one->source->paid_at->toIso8601String(), 'readyOn' => $one->status === 'waiting' ? $one->ready_on?->toIso8601String() : null,
            ]),
            'coming' => $this->coming($user), 'bank' => ($known = $bank->of($user->id)) === null ? null : ['status' => $known['status'], 'end' => $known['end']], 'canMove' => $features->enabled('module.payouts', $user),
            'how' => RewardRule::query()->where('status', 'live')->orderBy('id')->get()->map(fn (RewardRule $one): array => ['name' => $one->name, 'words' => $one->read()->words($one->kind, $one->part)]),
        ]);
    }
}
