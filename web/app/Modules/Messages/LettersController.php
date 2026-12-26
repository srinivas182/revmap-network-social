<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\PictureMaker;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\People\Contracts\Memberships;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Every email of the platform, in the words of HQ, and the emails HQ writes itself. */
final class LettersController
{
    public function __construct(private readonly Audit $audit) {}

    public function index(#[CurrentUser] User $user, Messenger $messenger, Features $features): Response
    {
        $editions = Edition::query()->orderByDesc('updated_at')->get();
        $changed = $editions->whereNotNull('key')->keyBy('key');
        $sends = DB::table('letter_sends')->orderBy('id')->get()->keyBy('edition_id');
        $month = DB::table('message_log')->where('kind', 'email')->where('created_at', '>=', now()->subDays(30))->selectRaw("count(*) as total, count(*) filter (where status = 'failed') as failed")->first();
        $days = DB::table('message_log')->where('kind', 'email')->where('created_at', '>=', now()->subDays(14))->selectRaw("to_char(created_at at time zone 'Australia/Melbourne', 'YYYY-MM-DD') as at, count(*) as total")->groupBy('at')->pluck('total', 'at');
        $today = CarbonImmutable::now('Australia/Melbourne');

        return Inertia::render('messages/letters', [
            'letters' => array_map(function (string $key, array $one) use ($changed): array {
                $edition = $changed->get($key);

                return ['key' => $key, 'group' => $one['group'], 'name' => $one['name'], 'when' => $one['when'], 'subject' => $edition === null ? $one['subject'] : str_replace('{subject}', $one['subject'], $edition->subject), 'changed' => $edition?->updated_at->toIso8601String()];
            }, array_keys(Library::all()), Library::all()),
            'own' => $editions->whereNull('key')->map(function (Edition $one) use ($sends): array {
                $last = $sends->get($one->id);

                return ['key' => $one->name(), 'name' => $one->name, 'subject' => $one->subject, 'at' => $one->updated_at->toIso8601String(), 'sent' => $last === null ? null : ['at' => CarbonImmutable::parse($last->created_at)->toIso8601String(), 'total' => (int) $last->total]];
            })->values(),
            'counts' => ['sent' => (int) ($month->total ?? 0), 'failed' => (int) ($month->failed ?? 0), 'changed' => $changed->count()],
            'days' => array_map(fn (int $back): array => ['at' => $at = $today->subDays($back)->toDateString(), 'total' => (int) ($days[$at] ?? 0)], range(13, 0)),
            'starts' => array_map(fn (string $key, array $one): array => ['key' => $key, 'name' => $one['name'], 'about' => $one['about']], array_keys(Starts::ALL), Starts::ALL),
            'canEmail' => $messenger->canEmail(), 'email' => $user->email,
        ]);
    }

    /** The email itself, on a page of its own: just as it is sent. */
    public function show(string $key): HttpResponse
    {
        return response((new LetterMail($this->letter($key)))->render());
    }

    public function edit(#[CurrentUser] User $user, AiDesk $desk, Messenger $messenger, Features $features, string $key): Response
    {
        $letter = $this->letter($key);
        $edition = $this->edition($key);
        $about = Library::all()[$key] ?? null;

        return Inertia::render('messages/letter', [
            'letter' => ['key' => $key, 'name' => $about['name'] ?? $edition?->name, 'when' => $about['when'] ?? null, 'isOwn' => $about === null, 'subject' => $edition === null ? '{subject}' : $edition->subject, 'blocks' => $edition === null ? Blocks::usual() : $edition->blocks, 'changed' => $about !== null && $edition !== null, 'canGoBack' => $edition?->was !== null],
            'example' => ['subject' => $letter->subject, 'title' => $letter->title, 'first' => $letter->firstName, 'lines' => $letter->lines, 'code' => $letter->code, 'button' => $letter->button, 'note' => $letter->note, 'items' => $letter->items],
            'marks' => $about === null ? array_intersect_key(Blocks::MARKS, ['first' => 1, 'company' => 1]) : Blocks::MARKS,
            'ai' => $desk->offer($user, null)['on'], 'canEmail' => $messenger->canEmail(), 'email' => $user->email, 'newsOn' => $features->enabled('messages.news', $user),
            'roles' => array_values(array_map(fn (Role $one): array => ['value' => $one->value, 'label' => $one->label()], array_filter(Role::cases(), fn (Role $one): bool => $one !== Role::Admin && $one !== Role::Buyer))),
        ]);
    }

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'start' => ['required', Rule::in(array_keys(Starts::ALL))]], ['name.required' => 'Give it a name.']);
        $start = Starts::ALL[$input['start']];
        $edition = Edition::query()->create(['name' => $input['name'], 'subject' => $start['subject'], 'blocks' => $start['blocks'], 'user_id' => $user->id]);
        Editions::forget();
        $this->audit->record('letter.added', "letter:{$edition->name()}", after: ['name' => $edition->name]);

        return redirect("/admin/emails/{$edition->name()}/edit");
    }

    public function save(#[CurrentUser] User $user, Request $request, string $key): RedirectResponse
    {
        $about = Library::all()[$key] ?? null;
        $edition = $this->edition($key);
        abort_if($about === null && $edition === null, 404);
        $input = $this->input($request, $about !== null);
        $name = $about['name'] ?? $request->validate(['name' => ['required', 'string', 'min:2', 'max:80']])['name'];
        $now = ['name' => $name, ...$input, 'user_id' => $user->id];
        $before = $edition?->subject;
        $edition === null
            ? Edition::query()->create([...$now, 'key' => $key])
            : $edition->update([...$now, 'was' => ['subject' => $edition->subject, 'blocks' => $edition->blocks]]);
        Editions::forget();
        $this->audit->record('letter.changed', "letter:{$key}", ['subject' => $before], ['subject' => $input['subject']]);

        return back()->with('message', $about === null ? 'Saved. Send yourself a test before you send it to people.' : 'Saved. Everyone gets these words from now on.');
    }

    /** One step back, and forward again. */
    public function back(string $key): RedirectResponse
    {
        $edition = $this->edition($key) ?? abort(404);
        $was = $edition->was ?? abort(409, 'There is no older version.');
        $edition->update([...$was, 'was' => ['subject' => $edition->subject, 'blocks' => $edition->blocks]]);
        Editions::forget();
        $this->audit->record('letter.back', "letter:{$key}");

        return back()->with('message', 'This is the version from before your last save.');
    }

    /** An email of the platform gets its usual words again. One of HQ is gone. */
    public function destroy(string $key): RedirectResponse
    {
        $edition = $this->edition($key) ?? abort(404);
        $isOwn = $edition->key === null;

        // The emails of a send wait in a line, and take their words when their turn comes.
        if ($isOwn && DB::table('letter_sends')->where('edition_id', $edition->id)->where('created_at', '>', now()->subHours(12))->exists()) {
            throw ValidationException::withMessages(['key' => 'This email is still on its way. You can remove it tomorrow.']);
        }

        $edition->delete();
        Editions::forget();
        $this->audit->record($isOwn ? 'letter.removed' : 'letter.reset', "letter:{$key}", ['name' => $edition->name]);

        return $isOwn ? redirect('/admin/emails')->with('message', 'Removed.') : back()->with('message', 'The usual words are back.');
    }

    /** What is on the screen now, before it is saved, just as a mail program gets it. */
    public function preview(Request $request): JsonResponse
    {
        [$letter, $input] = $this->tried($request);
        $mail = new LetterMail($letter, $input['blocks'], $input['subject']);

        return response()->json(['subject' => $mail->envelope()->subject, 'html' => $mail->render()]);
    }

    public function test(#[CurrentUser] User $user, Request $request, Messenger $messenger): RedirectResponse
    {
        abort_unless($messenger->canEmail(), 422, 'Email is not on yet.');
        $key = $this->key($request);

        if ($request->has('blocks')) {
            [$letter, $input] = $this->tried($request);
            Mail::to($user->email)->queue(new LetterMail($letter, $input['blocks'], $input['subject']));
        } else {
            $messenger->email($user->email, $this->letter($key));
        }

        $this->audit->record('messages.test-sent', "letter:{$key}");

        return back()->with('message', "Sent to {$user->email}.");
    }

    public function picture(Request $request, PictureMaker $pictures): JsonResponse
    {
        $file = $request->validate(['picture' => ['required', 'file', 'max:12288', 'mimes:jpg,jpeg,png,webp']], ['picture.max' => 'Use a picture under 12 MB.', 'picture.mimes' => 'Use a JPG, PNG or WebP picture.'])['picture'];

        try {
            return response()->json(['src' => $pictures->forEmail('letters', (string) $file->get())]);
        } catch (BadPicture $problem) {
            throw ValidationException::withMessages(['picture' => $problem->getMessage()]);
        }
    }

    /** AI writes a first version. A person reads it, changes it and saves it. */
    public function draft(#[CurrentUser] User $user, Request $request, AiDesk $desk): JsonResponse
    {
        $input = $request->validate(['about' => ['required', 'string', 'min:5', 'max:1000'], 'now' => ['nullable', 'string', 'max:6000']], ['about.required' => 'Write what the email is about.', 'about.min' => 'Write a little more.']);
        $reply = $desk->ask($user, null, Task::EmailDraft, Drafts::RULES, "What the email must say: {$input['about']}".(($input['now'] ?? '') === '' ? '' : "\n\nThe email as it is now, to improve:\n{$input['now']}"), 220, fn (string $text): bool => Drafts::read($text) !== null);

        return response()->json(['email' => $reply->text === null ? null : Drafts::read($reply->text), 'problem' => $reply->problem()]);
    }

    /** How many get it, before anyone presses Send. */
    public function people(Request $request, Memberships $members): JsonResponse
    {
        $people = $members->with($this->role($request));

        return response()->json(['bell' => (clone $people)->count(), 'email' => DB::table('alert_choices')->whereIn('user_id', $people->select('id'))->where('email->'.AlertKind::News->value, true)->count()]);
    }

    public function send(#[CurrentUser] User $user, Request $request, Features $features, Memberships $members, string $key): RedirectResponse
    {
        abort_unless($features->enabled('messages.news', $user), 404);
        $edition = $this->edition($key) ?? abort(404);
        abort_if($edition->key !== null, 409, 'The platform sends this email by itself.');
        $request->validate(['sure' => ['accepted']], ['sure.accepted' => 'Tick the box first.']);
        $role = $this->role($request);
        $to = $role === null ? 'everyone' : $role->value;
        $total = $members->with($role)->count();

        if ($total === 0) {
            throw ValidationException::withMessages(['role' => 'Nobody has this role yet.']);
        }

        if (DB::table('letter_sends')->where(['edition_id' => $edition->id, 'role' => $to])->where('created_at', '>', now()->subDay())->exists()) {
            throw ValidationException::withMessages(['role' => 'These people got this email today. Wait until tomorrow.']);
        }

        $send = DB::table('letter_sends')->insertGetId(['edition_id' => $edition->id, 'role' => $to, 'total' => $total, 'user_id' => $user->id, 'created_at' => now()]);
        SendNews::dispatch($edition->id, $send, $role?->value)->afterCommit();
        $this->audit->record('letter.sent', "letter:{$key}", after: ['name' => $edition->name, 'to' => $to, 'people' => $total]);

        return back()->with('message', 'It is on its way.');
    }

    /** From the email, without signing in. The signature proves the link is ours. */
    public function stop(int $id): Response
    {
        abort_unless(User::query()->whereKey($id)->exists(), 404);
        $choices = Choices::of($id);
        $choices->email = [...$choices->email, AlertKind::News->value => false];
        $choices->save();

        return Inertia::render('messages/stopped');
    }

    private function role(Request $request): ?Role
    {
        $all = array_map(fn (Role $one): string => $one->value, array_filter(Role::cases(), fn (Role $one): bool => $one !== Role::Admin));
        $role = $request->validate(['role' => ['required', Rule::in(['everyone', ...$all])]], ['role.required' => 'Choose who gets it.'])['role'];

        return $role === 'everyone' ? null : Role::from($role);
    }

    private function edition(string $key): ?Edition
    {
        return str_starts_with($key, 'own.') ? Edition::query()->whereNull('key')->find((int) substr($key, 4)) : Edition::query()->where('key', $key)->first();
    }

    private function letter(string $key): Letter
    {
        $own = str_starts_with($key, 'own.') ? $this->edition($key) : null;

        return $own === null ? (Library::example($key) ?? abort(404)) : new Letter($own->subject, $own->name, 'Sam', [], stop: url('/alerts'), key: $key);
    }

    private function key(Request $request): string
    {
        return (string) $request->validate(['key' => ['required', 'string', 'max:40']])['key'];
    }

    /** @return array{subject: string, blocks: list<array<string, mixed>>} */
    private function input(Request $request, bool $isSystem): array
    {
        $input = $request->only(['subject', 'blocks']);
        Blocks::check($input, $isSystem)->validate();

        return ['subject' => (string) $input['subject'], 'blocks' => Blocks::tidy(array_values($input['blocks']))];
    }

    /** @return array{Letter, array{subject: string, blocks: list<array<string, mixed>>}} */
    private function tried(Request $request): array
    {
        $key = $this->key($request);

        return [$this->letter($key), $this->input($request, ! str_starts_with($key, 'own.'))];
    }
}
