<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Tools\Contracts\HomesElsewhere;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** One folder: its homes, notes, documents and people. */
final class FolderController
{
    private const MOST_PEOPLE = 20;

    /** Emails to strangers go out in the name of SRE, so nobody sends many. */
    private const MOST_A_DAY = 20;

    public function __construct(private readonly FolderFiles $files, private readonly HomesElsewhere $elsewhere) {}

    public function show(#[CurrentUser] User $user, Request $request, Messenger $messenger, int $id): Response
    {
        $folder = Folder::query()->openTo($user)->with(['owner:id,name', 'people:id,name,email'])->findOrFail($id);
        $level = $folder->levelOf($user);
        $runs = in_array($level, ['owner', 'manage'], true);
        $homes = DB::table('saved_homes')->where('folder_id', $id)->leftJoin('search_homes', 'search_homes.listing_id', '=', 'saved_homes.listing_id')->leftJoin('users', 'users.id', '=', 'saved_homes.user_id')->orderByDesc('saved_homes.id')->limit(500)->get(['saved_homes.id', 'saved_homes.listing_id', 'note', 'card', 'users.name as by']);
        $named = $homes->mapWithKeys(fn (stdClass $one): array => [(int) $one->listing_id => $one->card === null ? 'A home that left the market' : (string) json_decode($one->card, true, flags: JSON_THROW_ON_ERROR)['address']]);

        return Inertia::render('search/folder', [
            'tab' => in_array($request->query('tab'), ['notes', 'files', 'people'], true) ? $request->query('tab') : 'homes',
            'folder' => ['id' => $folder->id, 'name' => $folder->name, 'about' => $folder->about, 'mine' => $level === 'owner', 'ofHome' => $folder->home_id !== null, 'level' => $level, 'owner' => $folder->owner->name, 'paused' => $folder->is_paused, 'until' => $folder->shared_until?->toIso8601String(), 'over' => $folder->shared_until?->isPast() ?? false, 'link' => $level === 'owner' ? url("/saved/join/{$folder->token}") : null],
            'homes' => $homes->map(SavedController::home(...)),
            'elsewhere' => $this->elsewhere->in($user, [$id])[$id] ?? [],
            'others' => Folder::query()->addableBy($user)->whereKeyNot($id)->orderBy('id')->limit(60)->get(['id', 'name']),
            'notes' => FolderNote::query()->with('user:id,name')->where('folder_id', $id)->latest('id')->limit(200)->get()->map(fn (FolderNote $one): array => ['id' => $one->id, 'body' => $one->body, 'by' => $one->user->name ?? 'Someone who left', 'isMine' => $one->user_id === $user->id, 'mayRemove' => $runs || $one->user_id === $user->id, 'home' => $one->listing_id === null ? null : ($named[$one->listing_id] ?? 'A home that is not in this folder any more'), 'at' => $one->created_at->toIso8601String()]),
            'files' => FolderFile::query()->with('user:id,name')->where('folder_id', $id)->where(fn ($any) => $any->where('is_shared', true)->orWhere('user_id', $user->id))->latest('id')->get()->map(fn (FolderFile $one): array => ['id' => $one->id, 'name' => $one->name, 'size' => $one->size, 'tag' => FolderFile::TAGS[$one->tag] ?? 'General', 'shared' => $one->is_shared, 'by' => $one->source !== null ? 'From the agent' : $one->user->name ?? 'Someone who left', 'mayChange' => $runs || $one->user_id === $user->id, 'at' => $one->created_at->toIso8601String()]),
            'people' => $folder->people->map(function (User $one) use ($runs): array {
                $line = $one->getRelationValue('pivot');
                $ends = $line?->getAttribute('ends_at');

                return ['id' => $one->id, 'name' => $one->name, 'email' => $runs ? $one->email : null, 'level' => (string) $line?->getAttribute('level'), 'kin' => Folder::KIN[$line?->getAttribute('kin')] ?? null, 'ends' => $ends === null ? null : CarbonImmutable::parse($ends)->toIso8601String()];
            }),
            'invites' => ! $runs ? [] : DB::table('saved_folder_invites')->where('folder_id', $id)->where('expires_at', '>', now())->orderByDesc('id')->get()->map(fn (stdClass $one): array => ['id' => (int) $one->id, 'name' => $one->name, 'email' => $one->email, 'level' => $one->level, 'ends' => CarbonImmutable::parse($one->expires_at)->toIso8601String()]),
            'tags' => FolderFile::TAGS, 'levels' => Folder::LEVELS, 'kin' => Folder::KIN, 'canEmail' => $messenger->canEmail(),
        ]);
    }

    public function update(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $this->run($user, $id)->update($request->validate(['name' => ['required', 'string', 'max:60'], 'about' => ['nullable', 'string', 'max:200']]));

        return back()->with('message', 'Saved.');
    }

    /** Open for the others, open until a day, or closed for now. Nobody is removed. */
    public function access(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $folder = Folder::query()->where('user_id', $user->id)->findOrFail($id);
        $input = $request->validate(['how' => ['required', Rule::in(['open', 'until', 'pause'])], 'until' => ['nullable', 'required_if:how,until', 'date', 'after:now', 'before:+2 years']], ['until.required_if' => 'Choose the day and time.', 'until.after' => 'Choose a time that is still to come.']);
        $folder->update(['is_paused' => $input['how'] === 'pause', 'shared_until' => $input['how'] === 'until' ? CarbonImmutable::parse((string) $input['until']) : null]);

        return back()->with('message', match ($input['how']) {
            'open' => 'The people in this folder can see it.', 'until' => 'After this time only you see the folder.', default => 'Only you see the folder now. Open it again any time.',
        });
    }

    public function note(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $folder = Folder::query()->addableBy($user)->findOrFail($id);
        $input = $request->validate(['body' => ['required', 'string', 'max:2000'], 'listing' => ['nullable', 'integer', Rule::exists('saved_homes', 'listing_id')->where('folder_id', $id)]], ['body.required' => 'Write something first.', 'listing.exists' => 'Choose a home of this folder.']);
        abort_if(FolderNote::query()->where('folder_id', $id)->count() >= 1000, 422, 'This folder has 1,000 notes. Please remove some first.');
        FolderNote::query()->create(['folder_id' => $folder->id, 'user_id' => $user->id, 'listing_id' => $input['listing'] ?? null, 'body' => trim((string) $input['body'])]);

        return back()->with('message', 'Your note is in the folder.');
    }

    public function removeNote(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $note = FolderNote::query()->findOrFail($id);
        $this->mayChange($user, $note->folder_id, $note->user_id);
        $note->delete();

        return back()->with('message', 'The note is gone.');
    }

    public function file(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $folder = Folder::query()->addableBy($user)->findOrFail($id);
        $input = $request->validate(['file' => FolderFiles::RULES, 'name' => ['required', 'string', 'max:120'], 'tag' => ['required', Rule::in(array_keys(FolderFile::TAGS))], 'shared' => ['required', 'boolean']], ['file.required' => 'Choose a file.', 'file.mimes' => 'Use a PDF or a photo.', 'file.max' => 'Use a file under 10 MB.', 'name.required' => 'Give it a name.']);
        $this->files->add($folder, $user, $request->file('file'), $input['name'], $input['tag'], (bool) $input['shared']);

        return back()->with('message', $input['shared'] ? 'Added. Everyone in this folder can open it.' : 'Added. Only you can open it.');
    }

    public function changeFile(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $file = FolderFile::query()->where(fn ($any) => $any->where('is_shared', true)->orWhere('user_id', $user->id))->findOrFail($id);
        $this->mayChange($user, $file->folder_id, $file->user_id);
        $file->update(['is_shared' => (bool) $request->validate(['shared' => ['required', 'boolean']])['shared']]);

        return back()->with('message', $file->is_shared ? 'Everyone in this folder can open it.' : 'It is private now.');
    }

    public function removeFile(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $file = FolderFile::query()->where(fn ($any) => $any->where('is_shared', true)->orWhere('user_id', $user->id))->findOrFail($id);
        $this->mayChange($user, $file->folder_id, $file->user_id);
        $this->files->drop($file);

        return back()->with('message', 'The document is gone.');
    }

    public function download(#[CurrentUser] User $user, int $id): HttpResponse
    {
        $file = FolderFile::query()->findOrFail($id);
        Folder::query()->openTo($user)->findOrFail($file->folder_id);
        // Private is private: not even the owner of the folder, or who manages it, sees what somebody else added for themselves (Pooja, 2 January 2027).
        abort_unless($file->is_shared || $file->user_id === $user->id, 404);

        return $this->files->open($file);
    }

    /** By email, so the other person needs no account yet. */
    public function invite(#[CurrentUser] User $user, Request $request, Messenger $messenger, int $id): RedirectResponse
    {
        $folder = $this->run($user, $id);
        $input = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80', 'not_regex:~[/@<>]|www\.~i'], 'email' => ['required', 'email:rfc,filter', 'max:190'], 'kin' => ['nullable', Rule::in(array_keys(Folder::KIN))], 'level' => ['required', Rule::in(array_keys(Folder::LEVELS))]], ['name.required' => 'Write their name.', 'name.not_regex' => 'Write their name only.', 'email.required' => 'Write their email.']);
        $email = Str::lower(trim((string) $input['email']));
        $problem = match (true) {
            $email === Str::lower($user->email) => 'This is your own email.',
            // Only the owner makes others as strong as that.
            $input['level'] === 'manage' && $folder->user_id !== $user->id => 'Only the owner can let someone manage the folder.',
            ! $messenger->canEmail() => 'Emails are not on yet. Send them the link instead.',
            $folder->people->contains(fn (User $one): bool => Str::lower($one->email) === $email) => 'This person is in the folder already.',
            $folder->people->count() + DB::table('saved_folder_invites')->where('folder_id', $id)->where('expires_at', '>', now())->where('email', '<>', $email)->count() >= self::MOST_PEOPLE => 'A folder can have '.self::MOST_PEOPLE.' people at most.',
            DB::table('saved_folder_invites')->where('by_id', $user->id)->where('created_at', '>', now()->subDay())->count() >= self::MOST_A_DAY => 'You invited '.self::MOST_A_DAY.' people today. You can invite more tomorrow.', default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['email' => $problem]);
        }

        $token = Str::random(40);
        // Nobody uses the name of a folder to send a link in our name.
        $called = preg_match('~[/@<>]|www\.|\.(com|net|au|ru|io)\b~i', $folder->name) === 1 ? 'a folder' : "the folder “{$folder->name}”";
        DB::table('saved_folder_invites')->upsert([['folder_id' => $id, 'by_id' => $user->id, 'name' => $input['name'], 'email' => $email, 'level' => $input['level'], 'kin' => $input['kin'] ?? null, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(14), 'created_at' => now()]], ['folder_id', 'email'], ['by_id', 'name', 'level', 'kin', 'token_hash', 'expires_at', 'created_at']);
        $count = DB::table('saved_homes')->where('folder_id', $id)->count();
        $messenger->email($email, new Letter("{$user->name} shares a folder of homes with you", "{$user->firstName()} wants to show you some homes", Str::before(trim((string) $input['name']), ' '), [
            "{$user->name} shares {$called} with you on Social Real Estate. It has {$count} ".Str::plural('home', $count).'.',
            ['view' => 'You can look at the homes, and at the notes and documents that they share.', 'add' => 'You can look at the homes, and add your own homes, notes and documents.', 'manage' => 'You can add homes, notes and documents, and invite others.'][$input['level']],
        ], button: 'Open the folder', link: url("/saved/invite/{$token}"), note: 'The link is for you alone and works for 14 days. You sign in or join first, which is free. You do not know this person? Then do nothing.', key: 'search.folder'));

        return back()->with('message', "We sent an email to {$input['name']}.");
    }

    public function accept(#[CurrentUser] User $user, string $token): RedirectResponse
    {
        $invite = DB::table('saved_folder_invites')->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->first() ?? abort(410, 'This invitation has ended, or was used already. Ask for a new one.');

        if (Str::lower($user->email) !== $invite->email) {
            return redirect('/saved')->with('message', 'This invitation is for another email. Sign in with the email that got it.')->with('tone', 'bad');
        }

        $this->letIn($user, $invite);

        return $this->into($user, (int) $invite->folder_id);
    }

    private function into(User $user, int $folder): RedirectResponse
    {
        return Folder::query()->openTo($user)->whereKey($folder)->exists() ? redirect("/saved/folders/{$folder}")->with('message', 'The folder is yours to see.') : redirect('/saved')->with('message', 'You are in. The owner has closed the folder for now.');
    }

    /** The same yes, without looking for the email: the invitation shows under Saved, for who has this email. */
    public function takeUp(#[CurrentUser] User $user, int $invite): RedirectResponse
    {
        $one = Invited::query($user)->where('saved_folder_invites.id', $invite)->first('saved_folder_invites.*') ?? abort(410, 'This invitation has ended, or was used already. Ask for a new one.');
        $this->letIn($user, $one);

        return $this->into($user, (int) $one->folder_id);
    }

    private function letIn(User $user, stdClass $invite): void
    {
        DB::transaction(function () use ($invite, $user): void {
            if (! Folder::query()->whereKey($invite->folder_id)->where('user_id', $user->id)->exists()) {
                DB::table('saved_folder_people')->upsert([['folder_id' => $invite->folder_id, 'user_id' => $user->id, 'level' => $invite->level, 'kin' => $invite->kin, 'ends_at' => null, 'created_at' => now()]], ['folder_id', 'user_id'], ['level', 'kin', 'ends_at']);
            }

            DB::table('saved_folder_invites')->where('id', $invite->id)->delete();
        });
    }

    public function endInvite(#[CurrentUser] User $user, int $id, int $invite): RedirectResponse
    {
        $this->run($user, $id);
        DB::table('saved_folder_invites')->where(['id' => $invite, 'folder_id' => $id])->delete();

        return back()->with('message', 'The invitation no longer works.');
    }

    public function changePerson(#[CurrentUser] User $user, Request $request, int $id, int $person): RedirectResponse
    {
        $folder = $this->run($user, $id);
        $input = $request->validate(['level' => ['required', Rule::in(array_keys(Folder::LEVELS))], 'ends' => ['nullable', 'date', 'after:now', 'before:+2 years']], ['ends.after' => 'Choose a time that is still to come.']);
        $now = DB::table('saved_folder_people')->where(['folder_id' => $id, 'user_id' => $person]);
        abort_if($folder->user_id !== $user->id && ($input['level'] === 'manage' || (clone $now)->value('level') === 'manage'), 403, 'Only the owner can change who manages the folder.');
        $now->update(['level' => $input['level'], 'ends_at' => isset($input['ends']) ? CarbonImmutable::parse((string) $input['ends']) : null]);

        return back()->with('message', 'Saved.');
    }

    /** Removes one person, and makes a new link so the old one cannot bring them back. */
    public function removePerson(#[CurrentUser] User $user, int $id, int $person): RedirectResponse
    {
        $folder = $this->run($user, $id);
        abort_if($folder->user_id !== $user->id && DB::table('saved_folder_people')->where(['folder_id' => $id, 'user_id' => $person])->value('level') === 'manage', 403, 'Only the owner can remove who manages the folder.');
        $folder->people()->detach($person);
        $folder->update(['token' => Str::random(32)]);

        return back()->with('message', 'They can no longer see this folder.');
    }

    public function removeEveryone(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $folder = Folder::query()->where('user_id', $user->id)->findOrFail($id);
        $folder->people()->detach();
        DB::table('saved_folder_invites')->where('folder_id', $id)->delete();
        $folder->update(['token' => Str::random(32)]);

        return back()->with('message', 'Only you can see this folder now.');
    }

    /** The owner, or somebody who may manage it. */
    private function run(User $user, int $id): Folder
    {
        $folder = Folder::query()->openTo($user)->with('people:id,email')->findOrFail($id);
        abort_unless(in_array($folder->levelOf($user), ['owner', 'manage'], true), 403, 'Only who manages the folder can do this.');

        return $folder;
    }

    private function mayChange(User $user, int $folderId, ?int $madeBy): void
    {
        $folder = Folder::query()->openTo($user)->findOrFail($folderId);
        abort_unless($madeBy === $user->id || in_array($folder->levelOf($user), ['owner', 'manage'], true), 403, 'Only who added it can change it.');
    }
}
