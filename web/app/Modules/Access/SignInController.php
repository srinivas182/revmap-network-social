<?php

declare(strict_types=1);

namespace App\Modules\Access;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class SignInController
{
    public function __construct(private readonly SignIn $signIn) {}

    public function show(): Response
    {
        return Inertia::render('access/login', ['now' => $this->signIn->view()]);
    }

    public function start(Request $request): RedirectResponse
    {
        $this->signIn->start($request->validate(['email' => ['required', 'string', 'email', 'max:255']])['email']);

        return redirect('/login');
    }

    public function choose(Request $request): RedirectResponse
    {
        $this->signIn->choose($request->validate(['way' => ['required', Rule::in(['email', 'text', 'password'])]])['way']);

        return redirect('/login');
    }

    public function answer(Request $request): RedirectResponse
    {
        $input = $request->validate(['answer' => ['required', 'string', 'max:200'], 'remember' => ['boolean']]);
        $user = $this->signIn->prove($input['answer']);

        if ($user === null) {
            return redirect('/login');
        }

        Auth::login($user, (bool) ($input['remember'] ?? false));
        $request->session()->regenerate();

        return redirect()->intended('/dashboard');
    }

    public function restart(): RedirectResponse
    {
        $this->signIn->restart();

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
