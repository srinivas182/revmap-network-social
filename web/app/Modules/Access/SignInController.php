<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Platform\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class SignInController
{
    private const TRIES = 5;

    public function show(): Response
    {
        return Inertia::render('access/sign-in');
    }

    public function store(Request $request, Audit $audit): RedirectResponse
    {
        $input = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        // One limit for the account and address together, one for the address alone.
        $limits = [
            'sign-in:'.sha1(Str::lower($input['email']).'|'.$request->ip()) => self::TRIES,
            'sign-in-address:'.sha1((string) $request->ip()) => self::TRIES * 6,
        ];

        foreach ($limits as $key => $tries) {
            if (RateLimiter::tooManyAttempts($key, $tries)) {
                $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

                throw ValidationException::withMessages([
                    'email' => "Too many tries. Please wait {$minutes} ".Str::plural('minute', $minutes).' and try again.',
                ]);
            }
        }

        $valid = Auth::attempt(
            ['email' => Str::lower($input['email']), 'password' => $input['password'], 'is_staff' => true],
            (bool) ($input['remember'] ?? false),
        );

        if (! $valid) {
            foreach (array_keys($limits) as $key) {
                RateLimiter::hit($key, 300);
            }

            throw ValidationException::withMessages(['email' => 'That email and password do not match.']);
        }

        RateLimiter::clear((string) array_key_first($limits));
        $request->session()->regenerate();
        $audit->record('staff.signed-in', 'user:'.Auth::id());

        return redirect()->intended('/admin');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
