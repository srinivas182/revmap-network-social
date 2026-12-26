<?php

declare(strict_types=1);

namespace App\Modules\Access;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The way to Google, Facebook or LinkedIn, and back. */
final class OtherAccountController
{
    public function go(Request $request, OtherAccounts $accounts, Provider $provider): RedirectResponse
    {
        return redirect()->away($accounts->door($provider, $request->string('role')->limit(30, '')->toString() ?: null));
    }

    public function back(Request $request, OtherAccounts $accounts, SignIn $signIn, Provider $provider): RedirectResponse
    {
        $found = $accounts->meet($provider);

        if ($found === null) {
            return redirect('/login')->with('problem', $request->has('error') ? "You stopped at {$provider->label()}. Try again, or use your email." : "{$provider->label()} did not answer as it should. Try again, or use your email.");
        }

        $user = $accounts->owner($found);

        if ($user !== null && $user->locked_at === null) {
            $user = $signIn->vouched($user);

            // Someone whose role needs it still takes the second step.
            if ($user === null) {
                return redirect('/login');
            }

            $accounts->link($user);
            Auth::login($user, true);
            $request->session()->regenerate();

            return redirect()->intended('/dashboard');
        }

        // An account that we have not linked, or that is locked, opens only with a code to its email.
        if ($found['email'] !== null && $signIn->knows($found['email'])) {
            $signIn->start($found['email'], isPerson: true);

            return redirect('/login');
        }

        return redirect('/join'.($found['role'] === null ? '' : '?role='.urlencode($found['role'])));
    }

    public function drop(Request $request, OtherAccounts $accounts, Provider $provider): RedirectResponse
    {
        $accounts->drop($request->user() ?? abort(401), $provider);

        return back()->with('message', "{$provider->label()} no longer opens your account.");
    }
}
