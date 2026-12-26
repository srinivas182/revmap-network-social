<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use App\Modules\Meet\Contracts\VideoRooms;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Answers\Asker;
use App\Platform\Roles\CurrentRole;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** For the visitor: who can call, when, and the page of a booked call. No account is needed. */
final class CallController
{
    private const SAY = ['name.regex' => 'Write your name with letters only.', 'phone.required' => 'We need a number to call you.', 'phone.regex' => 'This does not look like a phone number.', 'at.required' => 'Choose a time.', 'agree.accepted' => 'Tick the box, so we may send it.', 'agreement.in' => 'Something changed on this page. Please open the form again.'];

    public function __construct(private readonly Booker $booker, private readonly PublicPeople $people, private readonly VideoRooms $rooms) {}

    /** The face beside the assistant: who gets the call from this page. */
    public function who(#[CurrentUser] ?User $user, Request $request): JsonResponse
    {
        $input = $this->place($request);
        $where = Where::find($request, $user, $input['home'], $input['agent']);
        $to = $user !== null && Ask::group(new Asker($user, app(CurrentRole::class)->get())) === 'workers' ? null : $where->to($where->home !== null ? 'home' : 'other', $user);
        $found = $to === null ? null : $this->booker->to($to['kind'], $to['id']);

        if ($to === null || $found === null || $found['agent'] === null || $found['agent'] === $user?->id) {
            return response()->json(['person' => null]);
        }

        $agent = $this->people->agents([$found['agent']])[$found['agent']] ?? null;

        return response()->json(['person' => [...$to, 'name' => $agent['name'] ?? $found['to'], 'photo' => self::photo($agent['photo'] ?? null), 'about' => $where->home !== null ? 'home' : 'other']]);
    }

    /** Agents to choose from: those with homes in a suburb, or one of an agency. */
    public function agents(Request $request, HomeLists $lists): JsonResponse
    {
        $slug = (string) $request->string('suburb')->limit(120, '');
        $ids = $slug === '' ? [] : $lists->agentsIn($slug, 6);
        $agents = $this->people->agents($ids);
        $agencies = $this->people->agencies(array_values(array_unique(array_filter(array_column($agents, 'agencyId')))));
        $rows = [];

        foreach ($ids as $id) {
            if (isset($agents[$id])) {
                $counts = $lists->counts('agent', $id);
                $rows[] = ['id' => $id, 'name' => $agents[$id]['name'], 'photo' => self::photo($agents[$id]['photo']), 'agency' => $agencies[$agents[$id]['agencyId'] ?? 0]['name'] ?? null, 'live' => $counts['buy'] + $counts['rent'], 'sold' => $counts['sold']];
            }
        }

        return response()->json(['agents' => $rows]);
    }

    public function show(#[CurrentUser] ?User $user, string $kind, int $id): JsonResponse
    {
        $to = $this->booker->to($kind, $id) ?? abort(404);

        return response()->json([...$this->booker->times($to['agent']), 'to' => $to['to'], 'agreement' => $to['agreement'], 'video' => $this->rooms->offers($to['agent']), 'name' => $user?->name, 'email' => $user?->email, 'phone' => $user?->phone]);
    }

    public function book(#[CurrentUser] ?User $user, Request $request, string $kind, int $id): JsonResponse
    {
        $to = $this->booker->to($kind, $id) ?? abort(404);
        $input = $request->validate([
            'name' => ['required', 'string', 'max:80', 'regex:/^[\pL\pM \'’.-]+$/u'], 'phone' => ['required', 'string', 'regex:/^[0-9+() -]{8,20}$/'], 'email' => ['nullable', 'email:rfc', 'max:190'], 'words' => ['nullable', 'string', 'max:500'],
            'about' => ['required', Rule::in(array_keys(Wish::ABOUT))], 'at' => ['required', 'date'], 'chat' => ['nullable', 'string', 'regex:/^[A-Za-z0-9-]{8,40}$/'], 'agree' => ['accepted'], 'agreement' => ['required', Rule::in([$to['agreement']])], 'video' => ['nullable', 'boolean'],
        ], self::SAY);

        // People never see this box. A program that fills in every box does.
        if (filled($request->input('company_url'))) {
            return response()->json(['ok' => true, 'link' => null]);
        }

        $place = $this->place($request);
        $person = ['name' => $input['name'], 'email' => $input['email'] ?? null, 'phone' => $input['phone'], 'words' => $input['words'] ?? null];
        $call = $this->booker->book($kind, $id, $to, $person, $input['about'], CarbonImmutable::parse($input['at'])->utc(), $user, Where::find($request, $user, $place['home'], $place['agent']), $input['chat'] ?? null, $request->boolean('video') && $this->rooms->offers($to['agent']));

        // Someone who is blocked gets the same answer as everyone, and nothing is sent.
        return response()->json(['ok' => true, 'link' => $call === null ? null : "/call/{$call->token}"]);
    }

    public function page(string $token): Response
    {
        $call = $this->find($token);

        return Inertia::render('assistant/call', ['call' => ['token' => $call->token, 'name' => Str::before($call->name, ' '), 'with' => $call->caller, 'about' => $call->about, 'phone' => $call->phone, 'video' => $call->status === 'booked' ? $call->room() : null, 'start' => $call->starts_at->toIso8601String(), 'end' => $call->ends_at->toIso8601String(), 'zone' => $call->zone, 'isOff' => $call->status === 'cancelled', 'isOver' => $call->ends_at->isPast(), 'reason' => $call->reason]]);
    }

    public function cancel(string $token): RedirectResponse
    {
        $call = $this->find($token);
        abort_unless($call->status === 'booked' && $call->starts_at->isFuture(), 409);
        $this->booker->cancel($call, true, null);

        return back()->with('message', 'Cancelled. They will not call.');
    }

    public function calendar(string $token): HttpResponse
    {
        return response($this->find($token)->invite()['text'], 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename="call.ics"']);
    }

    /** The app is not on this address, so it needs the whole one. */
    private static function photo(?string $path): ?string
    {
        return $path === null ? null : url($path);
    }

    private function find(string $token): Call
    {
        return Call::query()->where('token', $token)->whereNull('cleared_at')->firstOrFail();
    }

    /** @return array{home: int|null, agent: int|null} */
    private function place(Request $request): array
    {
        $input = $request->validate(['home' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1']]);

        return ['home' => isset($input['home']) ? (int) $input['home'] : null, 'agent' => isset($input['page']) ? (int) $input['page'] : null];
    }
}
