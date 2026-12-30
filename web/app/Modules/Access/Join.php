<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\People\Contracts\Faces;
use App\Modules\People\Contracts\Memberships;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Creates an account. The email is proved with a code before anything is saved. */
final class Join
{
    private const SESSION = 'join';

    public function __construct(
        private readonly Request $request,
        private readonly Codes $codes,
        private readonly Messenger $messenger,
        private readonly Memberships $memberships,
        private readonly Audit $audit,
        private readonly ShareTrail $trail,
        private readonly OtherAccounts $accounts,
        private readonly Features $features,
        private readonly Faces $faces,
    ) {}

    /** @param array{role: string, name: string, email: string} $input */
    public function start(array $input): void
    {
        $input['email'] = Str::lower($input['email']);
        $this->request->session()->put(self::SESSION, $input);
        $this->send();
    }

    public function send(): void
    {
        $input = $this->input();
        $this->codes->limit($input['email'], $this->request->ip());
        $first = Str::before($input['name'], ' ');

        if (User::query()->where('email', $input['email'])->exists()) {
            $this->messenger->email($input['email'], new Letter(
                subject: 'You already have an account',
                title: 'Welcome back',
                firstName: $first,
                lines: ['This email already has a Social Real Estate account. Sign in, then add another role from Login As at the top right.'],
                button: 'Sign in', link: url('/login'),
                key: 'access.known',
            ));

            return;
        }

        $code = $this->codes->make('join', $input['email']);
        $this->messenger->email($input['email'], new Letter(
            subject: "{$code} is your code to join",
            title: 'Welcome to Social Real Estate',
            firstName: $first,
            lines: ['Enter this code to finish joining. It works once, for 10 minutes.'],
            code: $code,
            note: 'If you did not ask to join, you can ignore this email.',
            key: 'access.join',
        ));
    }

    public function finish(string $code): User
    {
        $input = $this->input();
        $key = 'join:'.sha1($input['email'].'|'.$this->request->ip());
        $number = (string) preg_replace('/\D/', '', $code);

        if (RateLimiter::tooManyAttempts($key, 10) || ! ($this->codes->check('join', $input['email'], $number) || TestCode::joins($input['email'], $number))) {
            RateLimiter::hit($key, 900);

            // Only a test server says straight out that the account is there. On the live site that would tell strangers who is a member.
            throw ValidationException::withMessages(['code' => TestCode::isOn() && User::query()->where('email', $input['email'])->exists() ? 'This email already has an account. Press Sign in below.' : 'That code is not right, or it is too old. Already have an account with this email? Then press Sign in below.']);
        }

        return $this->create($input);
    }

    /**
     * Google looks after this address itself and says whose it is, so a code would prove nothing more.
     *
     * @param  array{role: string, name: string, email: string}  $input
     */
    public function vouched(array $input): ?User
    {
        $input['email'] = Str::lower($input['email']);
        $found = $this->accounts->waiting();

        return $found !== null && $found['sure'] && $found['email'] === $input['email'] && ! User::query()->where('email', $input['email'])->exists() ? $this->create($input) : null;
    }

    /** @param array{role: string, name: string, email: string} $input */
    private function create(array $input): User
    {
        $user = DB::transaction(function () use ($input): User {
            $user = new User(['name' => $input['name'], 'email' => $input['email']]);
            $user->forceFill(['email_verified_at' => now(), 'introduced_by' => $this->introducer()])->save();
            $this->trail->joined($this->request, $user);
            $this->memberships->join($user, Role::from($input['role']));
            $this->audit->record('person.joined', 'user:'.$user->id, after: ['role' => $input['role']]);

            return $user;
        });

        $this->accounts->link($user, isNew: true);
        $this->request->session()->forget(self::SESSION);

        return $user;
    }

    /** @return array{role: string, name: string, email: string}|null */
    public function waiting(): ?array
    {
        return $this->request->session()->get(self::SESSION);
    }

    /** @return array{role: string, name: string, email: string} */
    private function input(): array
    {
        return $this->waiting() ?? throw ValidationException::withMessages(['code' => 'Please start again.'])->redirectTo('/join');
    }

    /** Who invited them, before they join, because that person will see their first name and role. */
    public function invitedBy(): ?string
    {
        $id = $this->features->enabled('module.network') ? $this->introducer() : null;

        return $id === null ? null : ($this->faces->of([$id])[$id]['name'] ?? null);
    }

    /** Whose link was opened later, when that is somebody else. */
    public function invitedLater(): ?string
    {
        $id = $this->features->enabled('module.network') ? $this->introducer(IntroducerLink::LATER) : null;

        return $id === null || $id === $this->introducer() ? null : ($this->faces->of([$id])[$id]['name'] ?? null);
    }

    private function introducer(string $cookie = IntroducerLink::COOKIE): ?int
    {
        $code = $this->request->cookie($cookie);

        return is_string($code) ? User::query()->where('share_code', $code)->whereNull('suspended_at')->value('id') : null;
    }
}
