<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\People\Contracts\Memberships;
use App\Modules\Shield\Contracts\Sign;
use App\Modules\Shield\Contracts\Watch;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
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
    private const SETUP = 'authenticator_setup';

    public function __construct(
        private readonly Devices $devices,
        private readonly Memberships $memberships,
        private readonly Messenger $messenger,
        private readonly Codes $codes,
        private readonly Audit $audit,
        private readonly SecondProofs $proofs,
        private readonly Features $features,
        private readonly Watch $watch,
        private readonly OtherAccounts $accounts,
    ) {}

    public function protect(#[CurrentUser] User $user): Response|RedirectResponse
    {
        return $this->devices->hasStrongSignIn($user) && ! $this->devices->mustAdd($user)
            ? redirect()->intended('/dashboard')
            : Inertia::render('access/protect', ['needed' => $this->needed($user), 'email' => $user->email, 'team' => $this->devices->mustAdd($user), 'app' => $this->features->enabled('access.authenticator', $user), 'setup' => $this->setup($user, request())]);
    }

    public function show(#[CurrentUser] User $user, Request $request): Response
    {
        return Inertia::render('access/security', [
            'passkeys' => $user->passkeys()->latest('id')->get()->map(fn (Passkey $passkey): array => [
                'id' => $passkey->id, 'name' => $passkey->name, 'usedAt' => $passkey->last_used_at?->toIso8601String(), 'addedAt' => $passkey->created_at?->toIso8601String(),
            ]),
            'hasPassword' => $user->password !== null, 'others' => $this->accounts->of($user),
            'phone' => $user->phone, 'phoneVerified' => $user->phone_verified_at !== null, 'canText' => $this->messenger->canText(),
            'twoStep' => $user->two_step || $this->needed($user), 'twoStepNeeded' => $this->needed($user),
            'app' => ['open' => $this->features->enabled('access.authenticator', $user) || $this->proofs->hasApp($user), 'since' => $this->proofs->appSince($user)?->toIso8601String(), 'left' => $this->proofs->codesLeft($user), 'setup' => $this->setup($user, $request), 'codes' => $request->session()->get('backup_codes')],
            'phoneWaiting' => $request->session()->get('phone_waiting'),
            'devices' => Device::query()->where('user_id', $user->id)->whereNull('ended_at')->latest('last_seen_at')->limit(20)->get()->map(fn (Device $device): array => [
                'id' => $device->id, 'name' => $device->name, 'seenAt' => $device->last_seen_at->toIso8601String(), 'here' => $device->id === $request->session()->get('device'), 'trusted' => $device->isTrusted() ? $device->trusted_until?->toIso8601String() : null, 'answer' => $device->answer,
            ]),
        ]);
    }

    public function password(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $user->update(['password' => $request->validate(['password' => ['required', 'string', 'max:200', Password::min(12), new NotLeaked($user)]])['password']]);
        $this->devices->signOutEverywhere($user, $request->session()->get('device'));
        $this->audit->record('person.password-changed', 'user:'.$user->id);
        $this->devices->changed($user, 'A new password was set.');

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

    /** Shows the QR code. Nothing is saved before the first code is right. */
    public function startApp(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        abort_unless($this->features->enabled('access.authenticator', $user), 404);
        $request->session()->put(self::SETUP, ['secret' => Totp::secret(), 'until' => now()->addMinutes(15)->getTimestamp()]);

        return back();
    }

    public function finishApp(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $code = (string) preg_replace('/\D/', '', $request->validate(['code' => ['required', 'string', 'max:20']])['code']);
        $setup = $this->setup($user, $request) ?? throw ValidationException::withMessages(['code' => 'This took too long. Close this and start again.']);

        if (! $this->proofs->addApp($user, $setup['secret'], $code)) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Wait for the next one in your app and type it.']);
        }

        $request->session()->forget(self::SETUP);
        $this->audit->record('person.app-added', 'user:'.$user->id);
        $this->devices->changed($user, 'An authenticator app was added.');

        return redirect('/account/security')->with('message', 'Your authenticator app is ready.')->with('backup_codes', $this->proofs->codesLeft($user) > 0 ? null : $this->proofs->newCodes($user));
    }

    public function dropApp(#[CurrentUser] User $user): RedirectResponse
    {
        $this->proofs->dropApp($user);
        $this->audit->record('person.app-removed', 'user:'.$user->id);
        $this->devices->changed($user, 'The authenticator app was removed.');

        return back()->with('message', 'The authenticator app is removed.');
    }

    public function backupCodes(#[CurrentUser] User $user): RedirectResponse
    {
        abort_unless($this->features->enabled('access.authenticator', $user) || $this->proofs->hasApp($user), 404);
        $codes = $this->proofs->newCodes($user);
        $this->audit->record('person.codes-made', 'user:'.$user->id);
        $this->devices->changed($user, 'Ten new backup codes were made. The old ones do not work any more.');

        return back()->with('backup_codes', $codes);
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

    /** Back to the page they came from. When a press sent them here, they hear that it still has to be done. */
    private function backToWork(Request $request): RedirectResponse
    {
        $back = redirect()->intended('/account/security');

        return $request->session()->pull(EnsureRecentSignIn::AGAIN) === true ? $back->with('message', EnsureRecentSignIn::AGAIN_WORDS) : $back;
    }

    public function confirm(#[CurrentUser] User $user, Request $request): Response|RedirectResponse|JsonResponse
    {
        // A face or a fingerprint was just enough.
        if ($request->boolean('done') && now()->getTimestamp() - (int) $request->session()->get(EnsureRecentSignIn::SESSION, 0) < 60) {
            return $this->backToWork($request);
        }

        $ways = [
            'email' => $user->email, 'hasPassword' => $user->password !== null, 'hasApp' => $this->proofs->hasApp($user),
            'hasPasskey' => $user->hasPasskeysEnabled(), 'canEmail' => $this->mayConfirmByEmail($user),
        ];

        return $request->wantsJson() ? response()->json($ways) : Inertia::render('access/confirm', $ways);
    }

    public function sendConfirm(#[CurrentUser] User $user, Request $request): RedirectResponse|JsonResponse
    {
        abort_unless($this->mayConfirmByEmail($user), 404);
        $this->codes->limit($user->email, $request->ip());
        $code = $this->codes->make('confirm', (string) $user->id);
        $this->messenger->email($user->email, new Letter(
            subject: "{$code} is your code", title: 'Confirm it is you', firstName: $user->firstName(),
            lines: ['Enter this code to change your sign-in details. It works once, for 10 minutes.'], code: $code,
            note: 'If you did not ask for this, sign out your other devices from the Security page.',
            key: 'access.confirm',
        ));

        return $request->wantsJson() ? response()->json(['ok' => true]) : back()->with('message', 'We sent a code to your email.');
    }

    public function storeConfirm(#[CurrentUser] User $user, Request $request): RedirectResponse|JsonResponse
    {
        $input = $request->validate(['way' => ['required', 'in:email,password,app'], 'answer' => ['required', 'string', 'max:200']]);
        $key = 'confirm:'.$user->id;

        $number = (string) preg_replace('/\D/', '', $input['answer']);

        $right = ! RateLimiter::tooManyAttempts($key, 6) && match ($input['way']) {
            'password' => $user->password !== null && Hash::check($input['answer'], $user->password),
            'app' => $this->proofs->checkApp($user, $number),
            default => $this->mayConfirmByEmail($user) && ($this->codes->check('confirm', (string) $user->id, $number) || (TestCode::knows($user->email) && hash_equals(TestCode::CODE, $number))),
        };

        if (! $right) {
            RateLimiter::hit($key, 600);
            $this->watch->note(Sign::Wrong, $user->email, $user);

            throw ValidationException::withMessages(['answer' => 'That is not right. Please try again.']);
        }

        RateLimiter::clear($key);
        $request->session()->put(EnsureRecentSignIn::SESSION, now()->getTimestamp());

        return $request->wantsJson() ? response()->json(['ok' => true]) : $this->backToWork($request);
    }

    /** Who holds money or details of others proves it with something stronger than their inbox, once they have that. */
    private function mayConfirmByEmail(User $user): bool
    {
        return ($this->messenger->canEmail() || TestCode::knows($user->email)) && ! ($this->needed($user) && $this->devices->hasStrongSignIn($user));
    }

    /** @return array{secret: string, link: string}|null */
    private function setup(User $user, Request $request): ?array
    {
        $setup = $request->session()->get(self::SETUP);

        return is_array($setup) && $setup['until'] > now()->getTimestamp() ? ['secret' => (string) $setup['secret'], 'link' => Totp::link((string) $setup['secret'], $user->email)] : null;
    }

    private function needed(User $user): bool
    {
        return $user->is_staff || $this->memberships->needsTwoSteps($user);
    }
}
