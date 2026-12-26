<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Billing\Contracts\Debts;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\People\Contracts\Memberships;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Closing an account. It is easy to find, works at once, and can be undone for 14 days by signing in. */
final class CloseController
{
    public const DAYS = 14;

    public function __construct(private readonly Devices $devices, private readonly Memberships $memberships, private readonly Debts $debts, private readonly Ledger $ledger, private readonly Features $features, private readonly GroupAccounts $groups, private readonly Messenger $messenger, private readonly Audit $audit) {}

    /** Open to everyone, because Google and Apple ask for a page about it. */
    public function show(#[CurrentUser] ?User $user): Response
    {
        return Inertia::render('access/close', ['days' => self::DAYS, 'signedIn' => $user !== null, 'why' => $user === null ? null : $this->whyNot($user)]);
    }

    public function close(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $request->validate(['sure' => ['accepted']], ['sure.accepted' => 'Tick the box first.']);
        $why = $this->whyNot($user);

        if ($why !== null) {
            throw ValidationException::withMessages(['sure' => $why]);
        }

        $user->forceFill(['closes_at' => now()->addDays(self::DAYS)])->save();
        $this->audit->record('account.closed', 'user:'.$user->id);
        $day = now('Australia/Melbourne')->addDays(self::DAYS)->format('j F');
        $this->messenger->email($user->email, new Letter('Your account is closed', 'Your account is closed', $user->firstName(), ["We remove your details on {$day}.", 'If you change your mind, sign in before that day, and everything is as it was.'], button: 'Sign in', link: url('/login'), note: 'If you did not do this, sign in now and change how you sign in.', key: 'access.closed'));
        $this->devices->signOutEverywhere($user);

        if (! $request->is('api/*')) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect('/login')->with('message', "Your account is closed. We remove your details on {$day}.");
    }

    /** People who depend on this account come first. */
    private function whyNot(User $user): ?string
    {
        return match (true) {
            $user->is_staff => 'You work for SRE. Ask the person who runs the team to take away your access first.',
            $this->memberships->owns($user) !== null => "You run {$this->memberships->owns($user)}. Ask SRE to give it to someone else or to close it first.",
            $this->groups->needs($user) !== null => "{$this->groups->needs($user)} needs two managers. Invite another one first, or ask SRE for help.",
            $this->debts->of($user) > 0 => 'You still have a bill to pay. Pay it first, or ask SRE for help.',
            $this->features->enabled('module.payouts', $user) && ($sums = $this->ledger->of($user->id))['leaving'] + max(0, $sums['ready']) >= 100 => 'There is still money in your wallet. Move it to your bank first, or ask SRE for help.',
            default => null,
        };
    }
}
