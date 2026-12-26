<?php

declare(strict_types=1);

namespace App\Modules\Access;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Each action gets the sign-in of its own request, never one that was kept from an earlier request. */
final class SignInController
{
    public function show(Request $request, SignIn $signIn, OtherAccounts $accounts): Response
    {
        return Inertia::render('access/login', ['now' => $signIn->view(), 'test' => TestCode::isOn(), 'others' => $accounts->open(), 'problem' => $request->session()->get('problem')]);
    }

    public function start(Request $request, SignIn $signIn): RedirectResponse
    {
        $signIn->start($request->validate(['email' => ['required', 'string', 'email', 'max:255']])['email']);

        return redirect('/login');
    }

    public function choose(Request $request, SignIn $signIn): RedirectResponse
    {
        $signIn->choose($request->validate(['way' => ['required', Rule::in(['email', 'text', 'password', 'app', 'backup'])]])['way']);

        return redirect('/login');
    }

    public function answer(Request $request, SignIn $signIn, OtherAccounts $accounts): RedirectResponse
    {
        $input = $request->validate(['answer' => ['required', 'string', 'max:200'], 'remember' => ['boolean'], 'trust' => ['boolean']]);
        $wasSecond = $signIn->isSecond();
        $user = $signIn->prove($input['answer']);

        if ($user === null) {
            return redirect('/login');
        }

        $wasLocked = $user->locked_at !== null;
        $accounts->link($user);
        Auth::login($user, (bool) ($input['remember'] ?? false));
        $request->session()->regenerate();

        if ($wasSecond && ($input['trust'] ?? false) && ($days = $signIn->trustDays()) > 0) {
            Device::query()->whereKey($request->session()->get('device'))->update(['trusted_until' => now()->addDays($days)]);
        }

        return $wasLocked ? redirect('/account/protect') : redirect()->intended('/dashboard');
    }

    public function restart(SignIn $signIn): RedirectResponse
    {
        $signIn->restart();

        return redirect('/login');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Device::query()->whereKey($request->session()->get('device'))->update(['ended_at' => now()]);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
