<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Listings\Contracts\OpenTime;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\VisitHome;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\RoleContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A thank-you with one question, on the same day. The words are ready; a person reads and sends them. */
final class FollowUpController
{
    private const RULES = 'You write a short thank-you from an Australian real estate agent to the people who visited a home. Use only the facts given. Never invent a price, a time, a promise, other buyers or pressure. Never say who the visitors are. Plain, warm English, no emojis, no capitals for effect. '
        .'Write two or three short paragraphs with a blank line between them, at most 80 words. Do not write a greeting or a name at the end: we add those. End by asking what they thought, because a button below the text lets them answer.';

    public function __construct(private readonly OpenTimes $times, private readonly CurrentRole $current) {}

    public function index(#[CurrentUser] User $user, AiDesk $desk): Response
    {
        $role = $this->current->get();
        $groups = self::waiting($user, $role)->orderByDesc('starts_at')->limit(300)->get()->groupBy(fn (Booking $one): string => $one->visit_id === null ? "b{$one->id}" : "v{$one->visit_id}");

        return Inertia::render('inspections/follow-up', [
            'groups' => $groups->map(function (Collection $some, string $key): ?array {
                $first = $some->firstOrFail();
                $home = $this->times->home($first->listing_id);

                return $home === null ? null : [
                    'key' => $key, 'address' => $home->fullAddress, 'zone' => $home->zone, 'start' => $first->starts_at->toIso8601String(), 'subject' => "Thank you for visiting {$home->address}", 'words' => $this->words($home),
                    'people' => $some->map(fn (Booking $one): array => ['id' => $one->id, 'name' => $one->name, 'email' => $one->agreed === null ? null : $one->email, 'phone' => $one->agreed === null ? null : $one->phone, 'agreed' => $one->agreed !== null, 'lead' => $one->lead_id])->values(),
                ];
            })->filter()->values(),
            'ai' => $desk->offer($user, $role?->agencyId),
        ]);
    }

    public function send(#[CurrentUser] User $user, Request $request, Post $post, Visits $visits, Messenger $messenger): RedirectResponse
    {
        abort_unless($messenger->canEmail(), 422, 'Email is not on yet.');
        $input = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer', 'distinct'], 'subject' => ['required', 'string', 'max:120'], 'words' => ['required', 'string', 'max:3000']]);
        $sent = 0;

        foreach (self::waiting($user, $this->current->get())->whereNotNull('email')->whereNotNull('agreed')->whereKey($input['ids'])->get() as $booking) {
            $home = $this->times->home($booking->listing_id);

            // Two people in one office may press at the same moment.
            if ($home !== null && Booking::query()->whereKey($booking->id)->whereNull('thanked_at')->update(['thanked_at' => now()]) === 1) {
                $post->thanks($booking, $home, $input['subject'], $input['words'], $user);
                $visits->tell($booking, $home, 'email', $input['words'], wants: [], by: $user->id);
                $sent++;
            }
        }

        return back()->with('message', $sent === 1 ? 'Sent to 1 person.' : "Sent to {$sent} people.");
    }

    /** Called them, or there is no way to write. */
    public function done(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        self::waiting($user, $this->current->get())->whereKey($request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']])['ids'])->update(['thanked_at' => now()]);

        return back()->with('message', 'Done.');
    }

    public function draft(#[CurrentUser] User $user, Request $request, AiDesk $desk): JsonResponse
    {
        $role = $this->current->get();
        $booking = self::waiting($user, $role)->whereKey((int) $request->validate(['id' => ['required', 'integer']])['id'])->firstOrFail();
        $home = $this->times->home($booking->listing_id) ?? abort(404);
        $next = $this->next($home);
        $facts = implode("\n", ["Home: {$home->address}", "Price: {$home->price}", $home->isRental ? 'It is for rent.' : 'It is for sale.', $next === null ? 'No other open home is planned.' : "Next open home: {$next}.", $booking->is_private ? 'It was a private visit.' : 'It was an open home.']);
        $reply = $desk->ask($user, $role?->agencyId, Task::VisitNote, self::RULES, $facts, 90);

        return response()->json(['text' => $reply->text, 'left' => $reply->left, 'problem' => $reply->problem()]);
    }

    /** @return Builder<Booking> people who came in the last two weeks and heard nothing yet */
    public static function waiting(User $user, ?RoleContext $role): Builder
    {
        return Booking::query()->ranBy($user, $role)->whereNotNull('came_at')->whereNull('thanked_at')->whereNull('cleared_at')->where('starts_at', '>', now()->subDays(14))->where('starts_at', '<', now());
    }

    private function words(VisitHome $home): string
    {
        $next = $this->next($home);

        return implode("\n\n", array_filter(["Thank you for coming to see {$home->address}.", $next === null ? null : "Would you like another look? The next open home is on {$next}.", 'What did you think of it? Press the button below. It takes a few seconds, and helps me find the right home for you.']));
    }

    private function next(VisitHome $home): ?string
    {
        $next = array_find($this->times->next($home->id), fn (OpenTime $one): bool => $one->start->isFuture());

        return $next === null ? null : Booking::when($next->start, $next->end, $home->zone);
    }
}
