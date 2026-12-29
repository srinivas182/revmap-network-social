<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Known\Known;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Support\PhoneNumber;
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
    public function __construct(private Book $book, private CurrentRole $current, private Audit $audit, private AgencyDirectory $directory, private OpenTimes $homes, private Features $features) {}

    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        $role = $this->role();
        $team = $role->agencyId === null || ! Book::runs($role) ? [] : $this->directory->team($role->agencyId);
        $search = trim((string) $request->string('search')->limit(80, ''));
        $tag = trim((string) $request->string('tag')->limit(40, '')) ?: null;
        $agent = isset($team[$request->integer('agent')]) ? $request->integer('agent') : null;
        $all = fn (): Builder => $this->book->of($user, $role);
        $page = $this->book->search($user, $role, $search)->when($tag !== null, fn (Builder $query) => $query->whereJsonContains('tags', $tag))->when($agent !== null, fn (Builder $query) => $query->where('agent_id', $agent))
            ->orderByRaw('lower(name)')->orderBy('id')->paginate(50)->withQueryString();
        $sum = $all()->toBase()->selectRaw("count(*) as total, count(*) filter (where agree in ('yes', 'client') and email is not null) as may, count(*) filter (where birthday is not null) as birthdays, count(*) filter (where bought_on is not null or sold_on is not null) as dates, count(*) filter (where created_at >= ?) as fresh, count(*) filter (where agree = 'ask' and email is not null) as ask, count(*) filter (where agent_id is null) as nobody", [now()->subDays(28)])->first();
        $tags = $all()->toBase()->selectRaw('jsonb_array_elements_text(tags) as tag, count(*) as total')->groupBy('tag')->orderByDesc('total')->orderBy('tag')->limit(14)->get();
        $missing = $this->book->missing($user, $role);

        return Inertia::render('contacts/index', [
            'search' => $search, 'tag' => $tag, 'agent' => $agent, 'team' => $team, 'tagWords' => Contact::TAGS, 'agree' => Contact::AGREE, 'homes' => $this->homes->sales($user, $role), 'rents' => $role->role === Role::PropertyManager || $all()->whereNotNull('lease_until')->exists(), 'hasAgency' => $role->agencyId !== null, 'isWork' => Book::isWork($role),
            'people' => array_map(fn (Contact $one): array => $this->card($one, $team), $page->items()), 'found' => $page->total(), 'older' => $page->nextPageUrl(), 'newer' => $page->previousPageUrl(),
            'counts' => array_map(intval(...), (array) $sum), 'tags' => $tags->map(fn (stdClass $one): array => ['label' => $one->tag, 'value' => (int) $one->total]),
            'byAgent' => $team === [] ? [] : $all()->toBase()->whereNotNull('agent_id')->selectRaw('agent_id, count(*) as total')->groupBy('agent_id')->orderByDesc('total')->limit(10)->get()->map(fn (stdClass $one): array => ['label' => $team[$one->agent_id] ?? 'Someone who left', 'value' => (int) $one->total]),
            'missing' => ['total' => count($missing), 'some' => array_map(fn (Known $one): array => ['name' => $one->name, 'from' => $one->from], array_slice($missing, 0, 5))],
            'hasCampaigns' => Book::isWork($role) && $this->features->enabled('module.campaigns', $user), 'hasTasks' => $this->features->enabled('module.tasks', $user), 'mayExport' => Book::runs($role),
            'opened' => $request->integer('open') > 0 && ($one = $all()->find($request->integer('open'))) !== null ? $this->whole($one, $team) : null,
        ]);
    }

    public function show(#[CurrentUser] User $user, int $id): JsonResponse
    {
        return response()->json($this->whole($this->find($user, $id), $this->team()));
    }

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $role = $this->role();
        $input = $this->read($user, $request, null);
        $this->book->of($user, $role)->count() < Book::MOST || throw ValidationException::withMessages(['name' => 'Your book is full.']);
        $one = Contact::query()->create([...$input, ...Book::owner($user, $role), 'agent_id' => $input['agent_id'] ?? $user->id]);
        $note = trim((string) $request->string('note')->limit(2000, ''));
        $note === '' || $one->note($note, $user->id);

        return redirect('/contacts')->with('message', "{$one->name} is in your contacts.");
    }

    public function update(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $one = $this->find($user, $id);
        $input = $this->read($user, $request, $one);
        $one->update(Book::runs($this->role()) ? $input : array_diff_key($input, ['agent_id' => 1]));

        return back()->with('message', 'Saved.');
    }

    public function note(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $one = $this->find($user, $id);
        $one->note((string) $request->validate(['words' => ['required', 'string', 'max:2000']], ['words.required' => 'Write a note first.'])['words'], $user->id);

        return response()->json($this->whole($one, $this->team()));
    }

    public function drop(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $one = $this->find($user, $id);
        $this->audit->record('contact.removed', "contact:{$one->id}");
        $one->delete();

        return redirect('/contacts')->with('message', 'Removed.');
    }

    /** What is in the file, before anyone is added. */
    public function look(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        ['people' => $people, 'skipped' => $skipped, 'has' => $has] = $this->file($request);

        return response()->json(['total' => count($people), 'skipped' => $skipped, 'has' => array_map(fn (string $key, string $words): array => ['label' => $words, 'value' => $has[$key]], array_keys(CardFile::WORDS), CardFile::WORDS), 'no' => count(array_filter($people, fn (array $one): bool => $one['agree'] === 'no')),
            'some' => array_map(fn (array $one): array => ['name' => $one['name'], 'email' => $one['email'], 'phone' => $one['phone'], 'tags' => Book::tags($one['tags'], array_filter($one, fn (mixed $value): bool => $value !== null))], array_slice($people, 0, 5))]);
    }

    public function import(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $agree = (string) $request->validate(['agree' => ['required', Rule::in(['yes', 'client', 'ask'])]], ['agree.required' => 'Say who these people are.'])['agree'];
        $sum = $this->book->addAll($user, $this->role(), $this->file($request)['people'], 'crm', $agree);
        // Who said that these people may get emails, and when. The law asks for this.
        $this->audit->record('contacts.imported', "user:{$user->id}", after: [...$sum, 'agree' => $agree]);

        return redirect('/contacts')->with('message', implode(' ', array_filter([$sum['new'] === 1 ? '1 new contact.' : number_format($sum['new']).' new contacts.', $sum['changed'] > 0 ? number_format($sum['changed']).' brought up to date.' : '', $sum['same'] > 0 ? number_format($sum['same']).' had nothing new.' : '', $sum['left'] > 0 ? number_format($sum['left']).' did not fit.' : ''])));
    }

    /** People from leads and clients. They stay as long as the lead would, and longer with a note. */
    public function known(#[CurrentUser] User $user): RedirectResponse
    {
        $role = $this->role();
        // Asking about one home is no yes to campaigns.
        $people = array_map(fn (Known $one): array => ['name' => mb_substr($one->name, 0, 120), 'email' => Contact::mail($one->email), 'phone' => $one->phone, 'tags' => $one->kind === 'buyer' ? ['Buyer'] : [], 'until' => $one->until], $this->book->missing($user, $role));
        $sum = $this->book->addAll($user, $role, $people, 'lead', 'ask');

        return back()->with('message', $sum['new'] === 1 ? '1 new contact.' : "{$sum['new']} new contacts.");
    }

    public function export(#[CurrentUser] User $user): StreamedResponse
    {
        $role = $this->role();
        abort_unless(Book::runs($role), 403, 'Ask the owner of your agency for a list.');
        $this->audit->record('contacts.exported', "user:{$user->id}");
        $people = $this->book->of($user, $role)->orderByRaw('lower(name)')->lazy(500);

        return Sheet::download('contacts.csv', ['Name', 'Email', 'Mobile', 'Address', 'Suburb', 'State', 'Postcode', 'Tags', 'Emails'], (function () use ($people) {
            foreach ($people as $one) {
                yield [$one->name, $one->email, $one->phone === null ? null : (str_starts_with($one->phone, '+') ? " {$one->phone}" : $one->phone), $one->address, $one->suburb, $one->state, $one->postcode, implode('; ', $one->tags), Contact::AGREE[$one->agree] ?? ''];
            }
        })());
    }

    private function role(): RoleContext
    {
        $role = $this->current->get();

        return $role !== null && Book::mayUse($role) ? $role : abort(404);
    }

    /** @return array<int, string> */
    private function team(): array
    {
        $role = $this->role();

        return $role->agencyId === null ? [] : $this->directory->team($role->agencyId);
    }

    private function find(User $user, int $id): Contact
    {
        return $this->book->of($user, $this->role())->findOrFail($id);
    }

    /** @return array{people: list<array<string, mixed>>, skipped: int, has: array<string, int>} */
    private function file(Request $request): array
    {
        $request->validate(['file' => ['required', 'file', 'max:10240']], ['file.required' => 'Choose the file from your CRM.', 'file.max' => 'This file is over 10 MB. Please split it.']);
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
        $role = $this->role();
        $day = ['nullable', 'date_format:Y-m-d', 'after:1950-01-01', 'before:+6 years'];
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'required_without:phone', 'email:rfc,filter', 'max:190'], 'phone' => ['nullable', 'string', 'max:20', new PhoneNumber], 'suburb' => ['nullable', 'string', 'max:80'],
            'tags' => ['nullable', 'array', 'max:20'], 'tags.*' => ['string', 'max:40'], 'birthday' => ['nullable', 'string', 'max:20'], 'bought_on' => $day, 'sold_on' => $day, 'appraised_on' => $day, 'lease_from' => $day, 'lease_until' => $day, 'agree' => ['required', Rule::in(array_keys(Contact::AGREE))],
            'agent_id' => ['nullable', Rule::in(array_keys($this->team()))], 'listing_id' => ['nullable', Rule::in(array_keys($this->homes->sales($user, $role)))],
        ], ['name.required' => 'Write a name.', 'email.required_without' => 'Give an email or a phone number.', 'email.email' => 'This does not look like an email.', '*.date_format' => 'Choose a date.']);
        $input['email'] = Contact::mail($input['email'] ?? null);
        $input['phone_key'] = Contact::key($input['phone'] ?? null);
        $input['tags'] = Book::tags($input['tags'] ?? [], array_filter($input, fn (mixed $value): bool => $value !== null));

        if (($input['birthday'] ?? null) !== null) {
            $input['birthday'] = CardFile::day($input['birthday'], false)?->format('md') ?? throw ValidationException::withMessages(['birthday' => 'Write it like 12 April.']);
        }

        $same = $this->book->same($user, $role, $input['email'], $input['phone'] ?? null, $one?->id);
        $same === null || throw ValidationException::withMessages([$same->email !== null && $same->email === $input['email'] ? 'email' : 'phone' => Book::runs($role) || $same->agent_id === $user->id ? "{$same->name} is in your contacts with this already." : 'A colleague has this contact already.']);

        return [...array_fill_keys(['phone', 'suburb', 'birthday', 'bought_on', 'sold_on', 'appraised_on', 'lease_from', 'lease_until', 'listing_id'], null), ...$input];
    }

    /**
     * @param  array<int, string>  $team
     * @return array<string, mixed>
     */
    private function card(Contact $one, array $team): array
    {
        return ['id' => $one->id, 'name' => $one->name, 'email' => $one->email, 'phone' => $one->phone, 'company' => $one->company, 'suburb' => $one->suburb, 'tags' => $one->tags, 'agree' => $one->agree, 'agent' => $team[$one->agent_id ?? 0] ?? null];
    }

    /**
     * @param  array<int, string>  $team
     * @return array<string, mixed>
     */
    private function whole(Contact $one, array $team): array
    {
        $notes = DB::table('contact_notes')->leftJoin('users', 'users.id', '=', 'contact_notes.user_id')->where('contact_id', $one->id)->orderByDesc('contact_notes.id')->limit(50)->get(['contact_notes.id', 'words', 'contact_notes.created_at', 'users.name']);

        return [...$this->card($one, $team), 'address' => $one->address, 'agentId' => $one->agent_id, 'listingId' => $one->listing_id, 'birthday' => $one->birthday === null ? null : date('j F', (int) mktime(12, 0, 0, (int) substr($one->birthday, 0, 2), (int) substr($one->birthday, 2), 2000)),
            'boughtOn' => $one->bought_on?->toDateString(), 'soldOn' => $one->sold_on?->toDateString(), 'appraisedOn' => $one->appraised_on?->toDateString(), 'leaseFrom' => $one->lease_from?->toDateString(), 'leaseUntil' => $one->lease_until?->toDateString(), 'wish' => $one->wish, 'until' => $one->until?->toIso8601String(),
            'notes' => $notes->map(fn (stdClass $note): array => ['id' => $note->id, 'words' => $note->words, 'by' => $note->name, 'at' => (string) $note->created_at])->all()];
    }
}
