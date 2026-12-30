<?php

declare(strict_types=1);

namespace App\Modules\Papers;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Listings\Contracts\VisitHome;
use App\Platform\Audit\Audit;
use App\Platform\Roles\CurrentRole;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** The documents of a home: the agent chooses for each one who gets it. */
final readonly class PapersController
{
    private const WANTED = 'papers.wanted';

    public const RULES = ['required', 'file', 'max:15360', 'mimes:pdf,jpg,jpeg,png,webp'];

    public function __construct(private Shelf $shelf, private OpenTimes $homes, private CurrentRole $current, private PublicHomes $public, private Audit $audit) {}

    /** For whoever sells the home. */
    public function index(#[CurrentUser] User $user, int $home): JsonResponse
    {
        abort_unless($this->homes->mayRun($user, $this->current->get(), $home), 404);

        return response()->json($this->list($home));
    }

    public function store(#[CurrentUser] User $user, Request $request, int $home): JsonResponse
    {
        abort_unless($this->homes->mayRun($user, $this->current->get(), $home), 404);
        $this->notSold($home);
        $input = $request->validate(['file' => self::RULES, 'kind' => ['required', Rule::in(array_keys(Paper::KINDS))], 'public' => ['required', 'boolean'], 'sent' => ['required', 'boolean']], ['file.required' => 'Choose a file.', 'file.mimes' => 'Use a PDF or a photo.', 'file.max' => 'Use a file under 15 MB.', 'kind.required' => 'Choose what it is.']);
        $paper = $this->shelf->add($home, $user, $request->file('file'), $input['kind'], (bool) $input['public'], (bool) $input['sent']);
        $this->audit->record('paper.added', "listing:{$home}", after: ['kind' => $paper->kind, 'public' => $paper->is_public, 'sent' => $paper->is_sent]);

        return response()->json($this->list($home));
    }

    public function change(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $paper = $this->mine($user, $id);
        $this->notSold($paper->listing_id);
        $input = $request->validate(['kind' => ['sometimes', Rule::in(array_keys(Paper::KINDS))], 'public' => ['sometimes', 'boolean'], 'sent' => ['sometimes', 'boolean']]);
        $paper->update(array_filter(['kind' => $input['kind'] ?? null, 'is_public' => isset($input['public']) ? (bool) $input['public'] : null, 'is_sent' => isset($input['sent']) ? (bool) $input['sent'] : null], fn (mixed $one): bool => $one !== null));
        $this->audit->record('paper.changed', "listing:{$paper->listing_id}", after: ['kind' => $paper->kind, 'public' => $paper->is_public, 'sent' => $paper->is_sent]);

        return response()->json($this->list($paper->listing_id));
    }

    public function drop(#[CurrentUser] User $user, int $id): JsonResponse
    {
        $paper = $this->mine($user, $id);
        $this->notSold($paper->listing_id);
        $this->shelf->drop($paper);
        $this->audit->record('paper.removed', "listing:{$paper->listing_id}", after: ['kind' => $paper->kind]);

        return response()->json($this->list($paper->listing_id));
    }

    /** On the page of the home. A paper that nobody may see is not even counted. */
    public function show(#[CurrentUser] ?User $user, int $home): JsonResponse
    {
        abort_if($this->public->find($home) === null, 404);
        $one = $this->homes->home($home) ?? abort(404);
        $all = Paper::query()->where('listing_id', $home)->orderBy('id')->get();

        return response()->json([
            'open' => $all->where('is_public', true)->map(fn (Paper $paper): array => ['id' => $paper->id, 'label' => Paper::KINDS[$paper->kind] ?? 'Other', 'name' => $paper->name, 'size' => $paper->size])->values(),
            'ask' => $all->where('is_sent', true)->map(fn (Paper $paper): string => Paper::KINDS[$paper->kind] ?? 'Other')->unique()->values(),
            'asked' => $user !== null && DB::table('home_paper_asks')->where(['listing_id' => $home, 'user_id' => $user->id])->whereNull('ended_at')->exists(),
            'agreement' => Shelf::agreement($one), 'link' => url("/papers/get/{$home}"),
        ]);
    }

    public function ask(#[CurrentUser] User $user, Request $request, int $home): JsonResponse
    {
        $one = $this->visible($home);
        $request->validate(['agree' => ['accepted'], 'agreement' => ['required', Rule::in([Shelf::agreement($one)])]], ['agree.accepted' => 'Tick the box, so we may send them.', 'agreement.in' => 'Something changed on this page. Please open it again.']);

        return response()->json(['folder' => $this->shelf->give($one, $user)]);
    }

    /**
     * The QR code leads here. Whoever read the words and joined for it gets the documents at once.
     * Everyone else comes to the page of the home, with the window open. Nobody gives a name away by opening a link.
     */
    public function get(#[CurrentUser] ?User $user, Request $request, int $home): RedirectResponse
    {
        $one = $this->visible($home);

        if ($user !== null && $request->session()->pull(self::WANTED) === $home) {
            return redirect("/saved/folders/{$this->shelf->give($one, $user)}?tab=files")->with('message', 'The home and its documents are here for you.');
        }

        return redirect($one->link.'?papers=1#documents');
    }

    /** A guest who agreed goes to sign in or to join, and comes back for the documents. */
    public function join(Request $request, int $home): RedirectResponse
    {
        $one = $this->visible($home);
        $input = $request->validate(['way' => ['required', Rule::in(['login', 'join'])], 'agreement' => ['required', Rule::in([Shelf::agreement($one)])]]);
        $request->session()->put([self::WANTED => $home, 'url.intended' => url("/papers/get/{$home}")]);

        return redirect($input['way'] === 'join' ? '/join?role=buyer' : '/login');
    }

    public function file(#[CurrentUser] ?User $user, int $id): HttpResponse
    {
        $paper = Paper::query()->findOrFail($id);
        $isHost = $user !== null && $this->homes->mayRun($user, $this->current->get(), $paper->listing_id);
        abort_unless($isHost || ($paper->is_public && $this->public->find($paper->listing_id) !== null), 404);

        return $this->shelf->open($paper);
    }

    private function visible(int $home): VisitHome
    {
        abort_if($this->public->find($home) === null, 404);

        return $this->homes->home($home) ?? abort(404);
    }

    /** A sold home stays as it was on the day of the sale, with its documents. */
    private function notSold(int $home): void
    {
        abort_if($this->public->find($home)?->status === 'sold', 409, 'This home is sold. Its documents cannot be changed.');
    }

    private function mine(User $user, int $id): Paper
    {
        $paper = Paper::query()->findOrFail($id);
        abort_unless($this->homes->mayRun($user, $this->current->get(), $paper->listing_id), 404);

        return $paper;
    }

    /** @return array<string, mixed> */
    private function list(int $home): array
    {
        return ['kinds' => Paper::KINDS, 'most' => Shelf::MOST, 'papers' => Paper::query()->where('listing_id', $home)->orderBy('id')->get()->map(fn (Paper $one): array => $one->toView()),
            'asks' => DB::table('home_paper_asks')->where('listing_id', $home)->whereNull('ended_at')->count(), 'left' => DB::table('home_paper_asks')->where('listing_id', $home)->whereNotNull('ended_at')->count()];
    }
}
