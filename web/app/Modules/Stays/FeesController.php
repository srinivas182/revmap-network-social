<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as AnyResponse;

/** What an owner pays for each home, and how to lift one higher. */
final class FeesController
{
    public function __construct(private readonly Desk $desk, private readonly Fees $fees) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $stays = Stay::query()->with('photos')->where('user_id', $user->id)->whereIn('status', ['live', 'unpaid', 'off'])->orderByRaw("case when status = 'unpaid' then 0 else 1 end")->orderBy('title')->get();
        $plans = Plan::query()->whereIn('stay_id', $stays->modelKeys())->get()->keyBy('stay_id');
        $today = Nights::today();

        return Inertia::render('stays/fees', [
            'isOn' => $this->fees->isOn(), 'week' => $this->fees->week($user->id) * 100, 'weeks' => $this->fees->weeks(), 'free' => Fees::time($this->fees->free()), 'month' => $this->fees->month($user->id), 'year' => $this->fees->year($user->id), 'feature' => $this->fees->feature($user->id),
            'stays' => $stays->map(function (Stay $one) use ($plans, $today): array {
                $plan = $plans->get($one->id);

                return [
                    'id' => $one->id, 'name' => $one->name(), 'place' => "{$one->suburb} {$one->state}", 'photo' => $one->photos->first()?->url('s'), 'status' => $one->status,
                    'plan' => $plan === null ? null : ['status' => $plan->status, 'cycle' => $plan->cycle, 'until' => $plan->until->toDateString(), 'left' => (int) $today->diffInDays($plan->until), 'kept' => $plan->kept, 'stops' => $plan->stops],
                    'featured' => $one->isFeatured() ? $one->featured_until?->toDateString() : null, 'boost' => $one->lift(), 'boosted' => $one->lift() > 0 ? $one->boosted_until?->toDateString() : null, 'rank' => $one->status === 'live' ? $this->rank($one) : null,
                ];
            })->values(),
        ]);
    }

    public function pay(#[CurrentUser] User $user, Request $request, int $id): AnyResponse
    {
        $input = $request->validate(['what' => ['required', Rule::in(Order::WHAT)], 'add' => ['exclude_unless:what,boost', 'required', 'integer', 'between:5,5000']], ['add.*' => 'Choose a whole number from $5 to $5,000.']);

        return Inertia::location($this->fees->pay($user, $this->desk->mine($user, $id), $input['what'], (int) ($input['add'] ?? 0)));
    }

    /** No more payments. The home stays until the last paid day. */
    public function stop(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $stops = (bool) $request->validate(['stops' => ['required', 'boolean']])['stops'];
        $plan = Plan::query()->where('stay_id', $this->desk->mine($user, $id)->id)->firstOrFail();
        $plan->update(['stops' => $stops]);

        return back()->with('message', $stops ? 'Stopped. Your home stays until '.$plan->until->format('j F').'.' : 'It goes on.');
    }

    /** @return array{at: int, of: int, next: int|null} the place among the homes of this town. next: dollars of the boost just above */
    private function rank(Stay $stay): array
    {
        $there = Stay::query()->where(['status' => 'live', 'postcode' => $stay->postcode])->get();
        $sorted = $there->sort(Finder::better(...))->values();
        $at = (int) $sorted->search(fn (Stay $one): bool => $one->id === $stay->id);
        $above = $sorted->take($at)->filter(fn (Stay $one): bool => ! $one->isFeatured())->last();

        return ['at' => $at + 1, 'of' => $there->count(), 'next' => $above instanceof Stay ? $above->lift() : null];
    }
}
