<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\People\Contracts\Memberships;
use App\Platform\Audit\Audit;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passkeys\Passkey;

/** Passkeys, password, mobile, second step and signed-in devices. */
final class SecurityController
{
    public function __construct(
        private readonly Devices $devices,
        private readonly Memberships $memberships,
        private readonly Messenger $messenger,
        private readonly Codes $codes,
        private readonly Audit $audit,
    ) {}

    public function protect(#[CurrentUser] User $user): Response|RedirectResponse
    {
        return $this->devices->hasStrongSignIn($user)
            ? redirect()->intended('/dashboard')
            : Inertia::render('access/protect', ['needed' => $this->needed($user), 'email' => $user->email]);
    }

    public function show(#[CurrentUser] User $user, Request $request): Response
    {
        return Inertia::render('access/security', [
            'passkeys' => $user->passkeys()->latest('id')->get()->map(fn (Passkey $passkey): array => [
                'id' => $passkey->id, 'name' => $passkey->name, 'usedAt' => $passkey->last_used_at?->toIso8601String(), 'addedAt' => $passkey->created_at?->toIso8601String(),
            ]),
            'hasPassword' => $user->password !== null,
            'phone' => $user->phone, 'phoneVerified' => $user->phone_verified_at !== null, 'canText' => $this->messenger->canText(),
            'twoStep' => $user->two_step || $this->needed($user), 'twoStepNeeded' => $this->needed($user),
            'phoneWaiting' => $request->session()->get('phone_waiting'),
            'devices' => Device::query()->where('user_id', $user->id)->whereNull('ended_at')->latest('last_seen_at')->limit(20)->get()->map(fn (Device $device): array => [
                'id' => $device->id, 'name' => $device->name, 'seenAt' => $device->last_seen_at->toIso8601String(), 'here' => $device->id === $request->session()->get('device'),
            ]),
        ]);
    }

    public function password(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $user->update(['password' => $request->validate(['password' => ['required', 'string', 'max:200', Password::min(12)]])['password']]);
        $this->devices->signOutEverywhere($user, $request->session()->get('device'));
        $this->audit->record('person.password-changed', 'user:'.$user->id);

        return $request->boolean('first') ? redirect()->intended('/dashboard') : back()->with('message', 'Password saved. Other devices were signed out.');
    }

    public function twoStep(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $on = $request->validate(['on' => ['required', 'boolean']])['on'];

        if ($on && ! $this->devices->hasStrongSignIn($user)) {
            return back()->with('message', 'Add a passkey or a password first.');
        }

        $user->forceFill(['two_step' => $on])->save();
        $this->audit->record('person.two-step-changed', 'user:'.$user->id, after: ['on' => (bool) $on]);

        return back()->with('message', $on ? 'Second step is on.' : 'Second step is off.');
    }

    public function phone(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        abort_unless($this->messenger->canText(), 404);
        $phone = Phone::tidy($request->validate(['phone' => ['required', 'string', 'max:20']])['phone'])
            ?? throw ValidationException::withMessages(['phone' => 'Enter an Australian mobile, such as 0412 345 678.']);

        $this->codes->limit($phone, $request->ip());
        $this->messenger->text($phone, $this->codes->make('phone', $user->id.$phone).' is your Social Real Estate code. Never share it.');
        $request->session()->put('phone_waiting', $phone);

        return back();
    }

    public function phoneCode(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $phone = (string) $request->session()->get('phone_waiting');

        if ($phone === '' || ! $this->codes->check('phone', $user->id.$phone, (string) preg_replace('/\D/', '', $request->string('code')->toString()))) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it is too old.']);
        }

        $user->forceFill(['phone' => $phone, 'phone_verified_at' => now()])->save();
        $request->session()->forget('phone_waiting');
        $this->audit->record('person.phone-verified', 'user:'.$user->id);

        return back()->with('message', 'Mobile saved.');
    }

    public function endDevice(#[CurrentUser] User $user, string $id): RedirectResponse
    {
        $this->devices->end($user, $id);

        return back()->with('message', 'That device is signed out.');
    }

    public function endOthers(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $this->devices->signOutEverywhere($user, $request->session()->get('device'));

        return back()->with('message', 'Every other device is signed out.');
    }

    public function confirm(#[CurrentUser] User $user): Response
    {
        return Inertia::render('access/confirm', [
            'email' => $user->email, 'hasPassword' => $user->password !== null,
            'hasPasskey' => $user->hasPasskeysEnabled(), 'canEmail' => $this->messenger->canEmail(),
        ]);
    }

    public function sendConfirm(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $this->codes->limit($user->email, $request->ip());
        $code = $this->codes->make('confirm', (string) $user->id);
        $this->messenger->email($user->email, new Letter(
            subject: "{$code} is your code", title: 'Confirm it is you', firstName: $user->firstName(),
            lines: ['Enter this code to change your sign-in details. It works once, for 10 minutes.'], code: $code,
            note: 'If you did not ask for this, sign out your other devices from the Security page.',
        ));

        return back()->with('message', 'We sent a code to your email.');
    }

    public function storeConfirm(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['way' => ['required', 'in:email,password'], 'answer' => ['required', 'string', 'max:200']]);
        $key = 'confirm:'.$user->id;

        $right = ! RateLimiter::tooManyAttempts($key, 6) && ($input['way'] === 'password'
            ? $user->password !== null && Hash::check($input['answer'], $user->password)
            : $this->codes->check('confirm', (string) $user->id, (string) preg_replace('/\D/', '', $input['answer'])));

        if (! $right) {
            RateLimiter::hit($key, 600);

            throw ValidationException::withMessages(['answer' => 'That is not right. Please try again.']);
        }

        RateLimiter::clear($key);
        $request->session()->put(EnsureRecentSignIn::SESSION, now()->getTimestamp());

        return redirect()->intended('/account/security');
    }

    private function needed(User $user): bool
    {
        return $user->is_staff || $this->memberships->needsTwoSteps($user);
    }
}
