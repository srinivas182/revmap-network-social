<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The page behind the link in an invitation. */
final class InvitationController
{
    public function show(string $token, Request $request, RoleRules $rules): Response
    {
        $invitation = Invitation::findOpen($token);
        $user = $request->user();

        return Inertia::render('people/invitation', [
            'token' => $token,
            'invitation' => $invitation === null ? null : ['agency' => $invitation->agency->name, 'role' => $invitation->role->label(), 'email' => $invitation->email],
            // Said before they press, with the way out.
            'other' => $invitation !== null && $user instanceof User && in_array($invitation->role, RoleRules::AGENTS, true) ? $rules->agencyOf($user->id, $invitation->agency_id) : null,
            'signedInAs' => $user instanceof User ? $user->email : null,
        ]);
    }

    /** The link came to this inbox, so the email is already proved. */
    public function accept(string $token, Request $request, Team $team, CurrentRole $current): RedirectResponse
    {
        $invitation = Invitation::findOpen($token) ?? abort(410);
        $user = $request->user();

        if (! $user instanceof User) {
            if (User::query()->where('email', $invitation->email)->exists()) {
                $request->session()->put('url.intended', url("/invite/{$token}"));

                return redirect('/login')->with('message', 'Sign in to accept the invitation.');
            }

            $input = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80', 'regex:/^[^<>:\/]+$/u'], 'agree' => ['accepted']]);
            $user = new User(['name' => $input['name'], 'email' => $invitation->email]);
            $user->forceFill(['email_verified_at' => now()])->save();
            app(People::class)->add($user, Role::Buyer);
            Auth::login($user, true);
            $request->session()->regenerate();
        }

        abort_unless(Str::lower($user->email) === $invitation->email, 403, 'This invitation is for another email.');

        $membership = $team->accept($invitation, $user);
        $current->switchTo($user, (string) $membership->id);

        return redirect($membership->status === 'active' ? '/dashboard' : "/checks/{$membership->id}")->with('message', "Welcome to {$invitation->agency->name}.");
    }
}
