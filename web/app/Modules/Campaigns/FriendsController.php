<?php

declare(strict_types=1);

namespace App\Modules\Campaigns;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Moments\Owner;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The few people whom a seller or a buyer wants to tell. Each one gets one question, and nothing more before a yes. */
final readonly class FriendsController
{
    /** Different members may ask the same person, but not more often than this in 30 days. */
    private const ASKED = 3;

    public function __construct(private CurrentRole $current, private Messenger $messenger, private Sender $sender) {}

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $role = $this->role();
        $input = $request->validate(['name' => ['required', 'string', 'max:60', 'not_regex:#[<>/@]|www\.#i'], 'email' => ['required', 'email:rfc,filter', 'max:190']], ['name.required' => 'Write a name.', 'name.not_regex' => 'Use letters only.', 'email.required' => 'Write an email.', 'email.email' => 'This does not look like an email.']);
        $refuse = fn (string $words): never => throw ValidationException::withMessages(['email' => $words]);
        ($this->sender->problem(new Owner(null, $user->id)) === null) || $refuse('This opens soon. Please try again later.');
        $email = Str::lower(trim((string) $input['email']));
        $person = Sender::person($email);
        $email !== Str::lower($user->email) || $refuse('That is your own email.');
        Friend::query()->where('user_id', $user->id)->count() < Friend::MOST || $refuse('You have '.Friend::MOST.' people. That is the most.');
        Friend::query()->where(['user_id' => $user->id, 'person' => $person])->doesntExist() || $refuse('You asked this person already.');
        // A no counts for everyone who asks later. We say nothing about it to the one who asks.
        $isAsked = Friend::query()->where('person', $person)->where(fn ($any) => $any->whereNotNull('said_no_at')->whereNull('said_yes_at'))->doesntExist() && Friend::query()->where('person', $person)->where('created_at', '>', now()->subDays(30))->count() < self::ASKED;
        $one = Friend::query()->create(['user_id' => $user->id, 'name' => trim((string) $input['name']), 'email' => $email, 'person' => $person, 'token' => Str::random(40)]);

        if ($isAsked) {
            $about = $role === Role::Seller ? 'the sale of a home' : 'a move to a new home';
            $this->messenger->email($email, new Letter("{$user->name} would like to tell you about {$about}", 'May we send you news?', Str::before($one->name, ' '), ["{$user->name} is on Social Real Estate and would like to tell you about {$about}.", 'It is four short emails at most. If you do nothing, you hear nothing more.'], button: 'Yes, tell me', link: url("/campaigns/friend/{$one->token}"), key: 'campaigns.friend'));
        }

        return back()->with('message', "We asked {$one->name}. After a yes, your news goes to them.");
    }

    public function drop(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $this->role();
        Friend::query()->where('user_id', $user->id)->findOrFail($id)->delete();

        return back()->with('message', 'Removed.');
    }

    public function move(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        abort_unless($this->role() === Role::Buyer, 404);
        $input = $request->validate(['day' => ['required', 'date_format:Y-m-d', 'after:-31 days', 'before:+2 years'], 'address' => ['required', 'string', 'max:160', 'not_regex:#https?://|www\.#i']], ['day.required' => 'Choose the day.', 'day.after' => 'This day is too long ago.', 'address.required' => 'Write the new address.', 'address.not_regex' => 'Write an address, no link.']);
        DB::table('campaign_moves')->upsert([['user_id' => $user->id, 'moves_on' => $input['day'], 'address' => Crypt::encryptString(trim((string) $input['address'])), 'created_at' => now(), 'updated_at' => now()]], ['user_id'], ['moves_on', 'address', 'updated_at']);

        return back()->with('message', 'Saved. Your emails use this day.');
    }

    /** For the friend. The page asks once more, because a virus check opens every link. */
    public function ask(string $token): Response
    {
        $one = $this->find($token);

        return Inertia::render('campaigns/friend', ['token' => $token, 'from' => User::query()->whereKey($one->user_id)->value('name'), 'said' => $one->said_no_at !== null ? 'no' : ($one->said_yes_at !== null ? 'yes' : null)]);
    }

    public function answer(Request $request, string $token): RedirectResponse
    {
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $this->find($token)->update($yes ? ['said_yes_at' => now(), 'said_no_at' => null] : ['said_no_at' => now()]);

        return redirect("/campaigns/friend/{$token}");
    }

    private function find(string $token): Friend
    {
        return Friend::query()->where('token', $token)->firstOrFail();
    }

    private function role(): Role
    {
        $role = $this->current->get();

        return $role !== null && $role->status === 'active' && in_array($role->role, [Role::Seller, Role::Buyer], true) ? $role->role : abort(404);
    }
}
