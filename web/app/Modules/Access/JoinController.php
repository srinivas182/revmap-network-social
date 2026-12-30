<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Roles\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class JoinController
{
    public function __construct(private readonly Join $join, private readonly Messenger $messenger, private readonly OtherAccounts $accounts) {}

    public function show(Request $request): Response
    {
        $with = $this->accounts->waiting();

        return Inertia::render('access/join', [
            'open' => $this->messenger->canEmail(),
            'test' => TestCode::isOn(),
            'by' => $this->join->invitedBy(), 'later' => $this->join->invitedLater(),
            'waiting' => $this->join->waiting(),
            'others' => $this->accounts->open(),
            'with' => $with === null ? null : ['label' => Provider::from($with['provider'])->label(), 'name' => $with['name'], 'email' => $with['email'] ?? '', 'sure' => $with['sure']],
            'chosen' => $request->string('role')->toString() ?: null,
            'roles' => array_map(fn (Role $role): array => [
                'key' => $role->value, 'label' => $role->label(), 'purpose' => $role->purpose(), 'checked' => $role->needsAbn(),
            ], Role::open()),
        ]);
    }

    /** Two people sent a link. Only the person who joins knows who it was. */
    public function other(Request $request): RedirectResponse
    {
        [$first, $later] = [$request->cookie(IntroducerLink::COOKIE), $request->cookie(IntroducerLink::LATER)];

        return is_string($first) && is_string($later) ? back()->withCookie(cookie(IntroducerLink::COOKIE, $later, 90 * 1440, sameSite: 'lax'))->withCookie(cookie(IntroducerLink::LATER, $first, 90 * 1440, sameSite: 'lax')) : back();
    }

    public function start(Request $request): RedirectResponse
    {
        abort_unless($this->messenger->canEmail(), 503);

        /** @var array{role: string, name: string, email: string} $input */
        $input = $request->validate([
            'role' => ['required', Rule::in(array_column(Role::open(), 'value'))],
            'name' => ['required', 'string', 'min:2', 'max:80', 'regex:/^[\pL\pM][\pL\pM \'’.,-]*$/u'],
            'email' => ['required', 'string', 'email:rfc,filter', 'max:255'],
            'agree' => ['accepted'],
        ], ['agree.accepted' => 'Please agree to join.', 'name.regex' => 'Write your real name, with letters only and no numbers.']);
        $user = $this->join->vouched($input);

        if ($user !== null) {
            return $this->enter($request, $user);
        }

        $this->join->start($input);

        return redirect('/join');
    }

    public function again(): RedirectResponse
    {
        $this->join->send();

        return back()->with('message', 'We sent a new code.');
    }

    public function change(Request $request): RedirectResponse
    {
        $request->session()->forget('join');

        return redirect('/join');
    }

    public function finish(Request $request): RedirectResponse
    {
        return $this->enter($request, $this->join->finish($request->validate(['code' => ['required', 'string', 'max:20']])['code']));
    }

    private function enter(Request $request, User $user): RedirectResponse
    {
        Auth::login($user, true);
        $request->session()->regenerate();

        // Whoever came for something, such as the documents of a home, gets there after the account is safe.
        return TestCode::isOn() ? redirect()->intended('/dashboard') : redirect('/account/protect');
    }
}
