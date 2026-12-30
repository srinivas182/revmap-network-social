<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** A member chooses how the money comes, and connects with Stripe on the pages of Stripe. */
final class StripeController
{
    public function __construct(private readonly StripeWay $stripe, private readonly Ways $ways) {}

    public function way(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $way = $request->validate(['way' => ['required', Rule::in(['bank', 'stripe'])]])['way'];
        $profile = $this->profile($user);

        if ($way === 'stripe' && ($profile->stripe_at === null || ! $this->ways->isOn('stripe'))) {
            throw ValidationException::withMessages(['way' => 'Connect with Stripe first.']);
        }

        $profile->update(['way' => $way]);

        return redirect('/payout')->with('message', $way === 'stripe' ? 'Your next payment comes through Stripe.' : 'Your next payment comes as a bank transfer.');
    }

    public function join(#[CurrentUser] User $user): Response
    {
        $profile = $this->profile($user);

        if (! $this->ways->isOn('stripe')) {
            throw ValidationException::withMessages(['way' => 'Stripe is not open now. Your bank transfer still works.']);
        }

        try {
            return Inertia::location($this->stripe->join($profile, $user));
        } catch (Refused $no) {
            report($no);

            throw ValidationException::withMessages(['way' => 'Stripe did not open. SRE looks at it. Your bank transfer still works.']);
        }
    }

    /** Back from Stripe, finished or not. We never believe the address, we ask Stripe. */
    public function back(#[CurrentUser] User $user): RedirectResponse
    {
        $profile = $this->profile($user);

        if ($profile->stripe_id === null || ! $this->ways->isOn('stripe')) {
            return redirect('/payout');
        }

        $wasReady = $profile->stripe_at !== null;
        $this->stripe->look($profile);
        $profile->stripe_at !== null && ! $wasReady && $profile->update(['way' => 'stripe']);

        return redirect('/payout')->with('message', $profile->stripe_at !== null ? 'Stripe knows you now. Your next payment comes through Stripe.' : (string) $profile->stripe_note);
    }

    private function profile(User $user): Profile
    {
        return Profile::query()->where('user_id', $user->id)->where('status', 'ok')->first() ?? throw ValidationException::withMessages(['way' => 'Tell us your tax and bank details first.']);
    }
}
