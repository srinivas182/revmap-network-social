<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** One person at a time: why they come first, what to ask, call, and on to the next. */
final class CallsController
{
    private const MOST = 25;

    public function __construct(private readonly Board $board, private readonly Settings $settings) {}

    public function index(#[CurrentUser] User $user, Request $request, Prep $prep, AiDesk $desk): Response
    {
        $late = now()->subHours((int) $this->settings->get('leads.late-hours'));
        $skipped = array_slice(array_map(intval(...), array_filter(explode(',', (string) $request->query('skip')), ctype_digit(...))), 0, self::MOST);
        $all = $this->queue($user)->limit(self::MOST)->get();
        // Someone who was skipped comes back at the end, and is never lost.
        $lead = $all->first(fn (Lead $one): bool => ! in_array($one->id, $skipped, true)) ?? $all->first();
        $done = DB::table('lead_events')->where('user_id', $user->id)->where('kind', 'call')->where('created_at', '>=', now('Australia/Melbourne')->startOfDay()->utc())->count();

        return Inertia::render('leads/calls', [
            'left' => $all->count(), 'done' => $done, 'skipped' => $skipped, 'ai' => $desk->offer($user, $this->board->agency()),
            'lead' => $lead === null ? null : ['id' => $lead->id, 'name' => $lead->name, 'phone' => $lead->phone, 'about' => $lead->about, 'message' => $lead->message, 'heat' => $lead->heat(), 'score' => $lead->score, 'reasons' => $lead->reasons, 'at' => $lead->created_at->toIso8601String(), 'late' => $lead->answered_at === null && $lead->created_at->lt($late), 'reminder' => $lead->remind_at?->isPast() === true || $lead->answered_at !== null ? ($lead->remind_of ?? 'You wanted to call again') : null, 'prep' => $prep->of($lead)],
            'next' => $all->reject(fn (Lead $one): bool => $one->id === $lead?->id)->take(5)->map(fn (Lead $one): array => ['id' => $one->id, 'name' => $one->name, 'about' => $one->about, 'heat' => $one->heat(), 'score' => $one->score])->values(),
        ]);
    }

    public function called(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $lead = $this->board->find($user, $id);
        $input = $request->validate(['how' => ['required', Rule::in(['spoke', 'message', 'none'])], 'words' => ['nullable', 'string', 'max:2000'], 'skip' => ['nullable', 'string', 'max:300', 'regex:/^[\d,]*$/']]);
        $spoke = $input['how'] === 'spoke';
        // Nobody spoke to them, so tomorrow it comes back by itself.
        $again = $spoke ? null : CarbonImmutable::tomorrow('Australia/Melbourne')->setTime(10, 0)->utc();
        DB::transaction(function () use ($lead, $user, $input, $spoke, $again): void {
            $lead->note('call', trim(['spoke' => 'Spoke with them', 'message' => 'Left a voicemail', 'none' => 'No answer'][$input['how']].(filled($input['words'] ?? null) ? ". {$input['words']}" : '')), $user->id);
            $lead->update(['remind_at' => $again, 'remind_of' => $spoke ? null : 'Call again', 'reminded_at' => null]);
            $lead->answered();
        });

        return redirect()->to('/leads/calls'.(filled($input['skip'] ?? null) ? '?skip='.$input['skip'] : ''))->with('message', $spoke ? 'Saved.' : 'Saved. We remind you tomorrow at 10.');
    }

    /** @return Builder<Lead> people with a phone who wait for a first answer, and those to call again today */
    private function queue(User $user): Builder
    {
        $today = now('Australia/Melbourne')->endOfDay()->utc();

        return $this->board->leads($user)->whereNotNull('phone')->whereNull('ended_at')->whereNull('cleared_at')
            ->where(fn (Builder $any) => $any->whereNull('answered_at')->orWhere('remind_at', '<=', $today))
            ->orderByRaw('(answered_at is null and created_at < ?) desc', [now()->subHours((int) $this->settings->get('leads.late-hours'))])->orderByDesc('score')->orderBy('id');
    }
}
