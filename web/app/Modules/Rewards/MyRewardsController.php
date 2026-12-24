<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Models\User;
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
    /** The member does not agree with a no. A person at SRE looks again. */
    public function again(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $words = $request->validate(['words' => ['required', 'string', 'min:10', 'max:500']], ['words.min' => 'Tell us a little more.'])['words'];
        $reward = Reward::query()->where('user_id', $user->id)->findOrFail($id);
        abort_unless($reward->mayAsk(), 409, 'You can ask once, within 30 days.');
        $reward->update(['asked_words' => $words, 'asked_at' => now()]);

        return back()->with('message', 'Thank you. A person looks at it again, and you hear from us.');
    }

    public function __invoke(#[CurrentUser] User $user): Response
    {
        $mine = fn () => Reward::query()->where('user_id', $user->id);
        $sum = $mine()->toBase()->selectRaw('status, sum(amount - back) as money, count(*) as total')->groupBy('status')->get()->keyBy('status');
        $start = CarbonImmutable::now('Australia/Melbourne')->startOfMonth()->subMonths(5);
        $months = $mine()->toBase()->where('status', 'ready')->where('ready_at', '>=', $start)->selectRaw("to_char(ready_at at time zone 'Australia/Melbourne', 'YYYY-MM') as month, sum(amount - back) as money")->groupBy('month')->pluck('money', 'month');

        return Inertia::render('rewards/mine', [
            'sums' => array_map(fn (string $key): array => ['key' => $key, 'label' => Reward::STATES[$key], 'money' => (int) ($sum[$key]->money ?? 0), 'total' => (int) ($sum[$key]->total ?? 0)], ['ready', 'waiting', 'check']),
            'months' => array_map(fn (int $ahead): array => ['at' => $at = $start->addMonths($ahead)->format('Y-m'), 'money' => (int) ($months[$at] ?? 0)], range(0, 5)),
            'rewards' => $mine()->with('source')->orderByDesc('id')->limit(100)->get()->map(fn (Reward $one): array => [
                'id' => $one->id, 'title' => $one->who === Who::Sharer ? 'You shared this home' : ($one->who === Who::Introducer ? rtrim($one->why[0] ?? 'You introduced someone', '.') : 'Someone you introduced brought a customer'), 'about' => ($one->who === Who::Sharer ? $one->source->about : Str::before($one->source->about, ', ')).', paid '.$one->source->paid_at->setTimezone('Australia/Melbourne')->format('j M'), 'left' => $one->left(), 'back' => $one->back, 'status' => $one->status, 'label' => Reward::STATES[$one->status],
                'mayAsk' => $one->mayAsk(), 'asked' => $one->asked_at !== null && $one->asked_done_at === null, 'why' => $one->why, 'reason' => $one->status === 'cancelled' ? $one->reason : null, 'paidAt' => $one->source->paid_at->toIso8601String(), 'readyOn' => $one->status === 'waiting' ? $one->ready_on?->toIso8601String() : null,
            ]),
            'how' => RewardRule::query()->where('status', 'live')->orderBy('id')->get()->map(fn (RewardRule $one): array => ['name' => $one->name, 'words' => $one->read()->words($one->kind, $one->part)]),
        ]);
    }
}
