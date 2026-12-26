<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use App\Models\User;
use App\Platform\Audit\Audit;
use App\Platform\Known\Known;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Support\Sheet;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class ContactsController
{
    public function __construct(private Book $book, private CurrentRole $current, private Audit $audit) {}

    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        $role = $this->current->get();
        $search = trim((string) $request->string('search')->limit(80, ''));
        $kind = isset(Contact::KINDS[(string) $request->query('kind')]) ? (string) $request->query('kind') : null;
        $star = $request->boolean('star');
        $all = fn (): Builder => $this->book->of($user, $role);
        $page = $this->book->search($user, $role, $search)->when($kind !== null, fn (Builder $query) => $query->where('kind', $kind))->when($star, fn (Builder $query) => $query->where('is_star', true))
            ->orderByRaw('lower(name)')->orderBy('id')->paginate(50)->withQueryString();
        $sum = $all()->toBase()->selectRaw('count(*) as total, count(*) filter (where is_star) as stars, count(*) filter (where phone is not null) as phones, count(*) filter (where email is not null) as mails, count(*) filter (where created_at >= ?) as fresh, count(*) filter (where agency_id is not null) as shared', [now()->subDays(28)])->first();
        $kinds = $all()->toBase()->selectRaw('kind, count(*) as total')->groupBy('kind')->orderByDesc('total')->pluck('total', 'kind');
        $missing = $this->book->missing($user, $role);

        return Inertia::render('contacts/index', [
            'search' => $search, 'kind' => $kind, 'star' => $star, 'kinds' => Contact::KINDS, 'mayShare' => Book::agency($role) !== null,
            'people' => array_map(fn (Contact $one): array => $this->card($one), $page->items()), 'found' => $page->total(), 'older' => $page->nextPageUrl(), 'newer' => $page->previousPageUrl(),
            'counts' => array_map(intval(...), (array) $sum), 'byKind' => $kinds->map(fn (mixed $total, string $key): array => ['label' => Contact::KINDS[$key] ?? 'Other', 'value' => (int) $total])->values(),
            'missing' => ['total' => count($missing), 'some' => array_map(fn (Known $one): array => ['name' => $one->name, 'from' => $one->from], array_slice($missing, 0, 5))],
            'opened' => $request->integer('open') > 0 && ($one = $all()->find($request->integer('open'))) !== null ? $this->whole($one, $user) : null,
        ]);
    }

    public function show(#[CurrentUser] User $user, int $id): JsonResponse
    {
        return response()->json($this->whole($this->find($user, $id), $user));
    }

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $role = $this->current->get();
        $input = $this->read($user, $request, null);
        $this->book->of($user, $role)->count() < Book::MOST || throw ValidationException::withMessages(['name' => 'Your book is full. Remove some people first.']);
        $one = Contact::query()->create([...$input, 'user_id' => $user->id, 'agency_id' => $request->boolean('shared') ? Book::agency($role) : null]);
        $note = trim((string) $request->string('note')->limit(2000, ''));
        $note === '' || $one->note($note, $user->id);

        return redirect('/contacts')->with('message', "{$one->name} is in your book.");
    }

    public function update(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $one = $this->find($user, $id);
        $input = $this->read($user, $request, $one);

        // Only who added them, or the office, decides whether the agency sees them.
        if (Book::mayRemove($one, $user, $this->current->get()) && $request->has('shared') && $one->user_id === $user->id) {
            $input['agency_id'] = $request->boolean('shared') ? ($one->agency_id ?? Book::agency($this->current->get())) : null;
        }

        $one->update($input);

        return back()->with('message', 'Saved.');
    }

    public function star(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $this->find($user, $id)->update(['is_star' => (bool) $request->validate(['on' => ['required', 'boolean']])['on']]);

        return back();
    }

    public function note(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $one = $this->find($user, $id);
        $one->note((string) $request->validate(['words' => ['required', 'string', 'max:2000']], ['words.required' => 'Write a note first.'])['words'], $user->id);

        return response()->json($this->whole($one, $user));
    }

    public function drop(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $one = $this->find($user, $id);
        abort_unless(Book::mayRemove($one, $user, $this->current->get()), 403);
        $one->agency_id === null || $this->audit->record('contact.removed', "contact:{$one->id}");
        $one->delete();

        return redirect('/contacts')->with('message', 'Removed.');
    }

    /** What is in the file, before anything is added. */
    public function look(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        ['people' => $people, 'skipped' => $skipped] = $this->file($request);
        $mine = $this->book->of($user, $this->current->get())->get(['email', 'phone_key']);
        $there = array_flip([...$mine->pluck('email')->filter()->all(), ...$mine->pluck('phone_key')->filter()->all()]);
        $known = count(array_filter($people, fn (array $one): bool => isset($there[$one['email'] ?? '']) || isset($there[Contact::key($one['phone']) ?? ''])));

        return response()->json(['total' => count($people), 'known' => $known, 'skipped' => $skipped, 'some' => array_map(fn (array $one): array => array_diff_key($one, ['note' => 1]), array_slice($people, 0, 6))]);
    }

    public function import(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $role = $this->current->get();
        $kind = (string) $request->validate(['kind' => ['required', Rule::in(array_keys(Contact::KINDS))]])['kind'];
        $sum = $this->book->addAll($user, $role, $this->file($request)['people'], 'file', $request->boolean('shared') ? Book::agency($role) : null, $kind);
        $this->audit->record('contacts.imported', "user:{$user->id}", after: $sum);

        return redirect('/contacts')->with('message', implode(' ', array_filter([$sum['new'] === 1 ? '1 person is new in your book.' : number_format($sum['new']).' people are new in your book.', $sum['filled'] > 0 ? "We filled in what was missing for {$sum['filled']}." : '', $sum['same'] > 0 ? "{$sum['same']} were there already." : '', $sum['left'] > 0 ? "{$sum['left']} did not fit." : ''])));
    }

    /** People from leads and clients. They stay as long as the lead would, and longer with a note. */
    public function known(#[CurrentUser] User $user): RedirectResponse
    {
        $role = $this->current->get();
        $people = array_map(fn (Known $one): array => ['name' => mb_substr($one->name, 0, 120), 'email' => Contact::mail($one->email), 'phone' => $one->phone, 'company' => null, 'note' => null, 'kind' => $one->kind, 'until' => $one->until], $this->book->missing($user, $role));
        $sum = $this->book->addAll($user, $role, $people, 'lead', null, 'other');

        return back()->with('message', $sum['new'] === 1 ? '1 person is new in your book.' : "{$sum['new']} people are new in your book.");
    }

    /** Their own people as a table. What the agency shares goes along only for the owner and the office. */
    public function export(#[CurrentUser] User $user): StreamedResponse
    {
        $role = $this->current->get();
        $isOffice = in_array($role?->role, [Role::Agency, Role::Staff], true);
        $this->audit->record('contacts.exported', "user:{$user->id}");
        $people = $this->book->of($user, $role)->when(! $isOffice, fn (Builder $query) => $query->where('user_id', $user->id))->orderByRaw('lower(name)')->lazy(500);

        return Sheet::download('contacts.csv', ['Name', 'Email', 'Phone', 'Company', 'Kind'], (function () use ($people) {
            foreach ($people as $one) {
                // A phone number that starts with + is no formula. A space before it keeps it whole in Excel.
                yield [$one->name, $one->email, $one->phone === null ? null : (str_starts_with($one->phone, '+') ? " {$one->phone}" : $one->phone), $one->company, Contact::KINDS[$one->kind] ?? 'Other'];
            }
        })());
    }

    private function find(User $user, int $id): Contact
    {
        return $this->book->of($user, $this->current->get())->findOrFail($id);
    }

    /** @return array{people: list<array{name: string, email: string|null, phone: string|null, company: string|null, note: string|null}>, skipped: int} */
    private function file(Request $request): array
    {
        $request->validate(['file' => ['required', 'file', 'max:5120']], ['file.required' => 'Choose a file.', 'file.max' => 'This file is over 5 MB. Please split it.']);
        $file = $request->file('file');

        try {
            return CardFile::read($file instanceof UploadedFile ? (string) $file->get() : '');
        } catch (RuntimeException $problem) {
            throw ValidationException::withMessages(['file' => $problem->getMessage()]);
        }
    }

    /** @return array<string, mixed> */
    private function read(User $user, Request $request, ?Contact $one): array
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'required_without:phone', 'email:rfc', 'max:190'], 'phone' => ['nullable', 'string', 'regex:/^[0-9+() -]{6,25}$/'], 'company' => ['nullable', 'string', 'max:120'], 'kind' => ['required', Rule::in(array_keys(Contact::KINDS))],
        ], ['name.required' => 'Write a name.', 'email.required_without' => 'Give an email or a phone number.', 'email.email' => 'This does not look like an email.', 'phone.regex' => 'This does not look like a phone number.']);
        $input['email'] = Contact::mail($input['email'] ?? null);
        $input['phone_key'] = Contact::key($input['phone'] ?? null);
        $same = $this->book->same($user, $this->current->get(), $input['email'], $input['phone'] ?? null, $one?->id);
        $same === null || throw ValidationException::withMessages([$same->email !== null && $same->email === $input['email'] ? 'email' : 'phone' => "{$same->name} is in your book with this already."]);

        return ['phone' => null, 'company' => null, ...$input];
    }

    /** @return array<string, mixed> */
    private function card(Contact $one): array
    {
        return ['id' => $one->id, 'name' => $one->name, 'email' => $one->email, 'phone' => $one->phone, 'company' => $one->company, 'kind' => $one->kind, 'star' => $one->is_star, 'shared' => $one->agency_id !== null];
    }

    /** @return array<string, mixed> */
    private function whole(Contact $one, User $user): array
    {
        $notes = DB::table('contact_notes')->leftJoin('users', 'users.id', '=', 'contact_notes.user_id')->where('contact_id', $one->id)->orderByDesc('contact_notes.id')->limit(50)->get(['contact_notes.id', 'words', 'contact_notes.created_at', 'users.name']);

        return [...$this->card($one), 'mayRemove' => Book::mayRemove($one, $user, $this->current->get()), 'isMine' => $one->user_id === $user->id, 'since' => $one->created_at->toIso8601String(), 'until' => $one->until?->toIso8601String(),
            'notes' => $notes->map(fn (stdClass $note): array => ['id' => $note->id, 'words' => $note->words, 'by' => $note->name, 'at' => (string) $note->created_at])->all()];
    }
}
