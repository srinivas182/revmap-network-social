<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use App\Models\User;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Settings\Settings;
use App\Platform\Support\SafeFiles;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** For someone who looks for a home to rent: one form, their papers, and where each application stands. */
final class RenterController
{
    public function __construct(private readonly Gate $gate, private readonly Desk $desk, private readonly SafeFiles $files, private readonly HomeLists $lists, private readonly PublicHomes $homes, private readonly Settings $settings) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $renter = Renter::query()->where('user_id', $user->id)->first();
        $papers = Paper::query()->where('user_id', $user->id)->orderBy('id')->get();
        $mine = Application::query()->with(['steps', 'references'])->where('user_id', $user->id)->orderByDesc('id')->limit(100)->get();
        $cards = collect($this->lists->some(array_values(array_unique($mine->pluck('listing_id')->map(intval(...))->all()))))->keyBy('id');
        $groups = Application::query()->whereIn('group_id', $mine->pluck('group_id')->filter())->selectRaw('group_id, count(*) as total')->groupBy('group_id')->pluck('total', 'group_id');

        return Inertia::render('rentals/mine', [
            ...$this->form($user, $renter, $papers), 'open' => $this->gate->isOpen($user), 'deleteDays' => (int) $this->settings->get('rentals.delete-days'), 'formMonths' => (int) $this->settings->get('rentals.form-months'),
            'applications' => $mine->map(fn (Application $one): array => ['id' => $one->id, 'home' => $cards->get($one->listing_id), 'status' => $one->status, 'label' => Application::LABELS[$one->status], 'isOpen' => $one->isOpen(), 'reason' => $one->reason, 'moveOn' => $one->move_on->toDateString(), 'code' => $one->isOpen() ? $one->code : null, 'together' => (int) ($groups[$one->group_id] ?? 1), 'wiped' => $one->wiped_at !== null, 'at' => $one->created_at->toIso8601String(), 'references' => ['asked' => $one->references->count(), 'answered' => $one->references->whereNotNull('answered_at')->count()], 'steps' => $one->steps->map(fn (Step $step): array => ['step' => $step->step, 'words' => $step->words, 'at' => $step->at->toIso8601String()])]),
        ]);
    }

    public function apply(#[CurrentUser] User $user, int $id): Response
    {
        abort_unless($this->gate->takes($id, $user), 404);
        $renter = Renter::query()->where('user_id', $user->id)->first();
        $home = $this->homes->find($id) ?? abort(404);

        return Inertia::render('rentals/apply', [
            ...$this->form($user, $renter, Paper::query()->where('user_id', $user->id)->orderBy('id')->get()), 'home' => $home->card, 'applied' => Application::query()->where(['listing_id' => $id, 'user_id' => $user->id])->whereIn('status', Application::OPEN)->exists(), 'keepMonths' => (int) $this->settings->get('rentals.keep-months'), 'deleteDays' => (int) $this->settings->get('rentals.delete-days'),
        ]);
    }

    public function send(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        abort_unless($this->gate->takes($id, $user), 404);
        $input = $request->validate(['move_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before:'.today()->addYear()->toDateString()], 'months' => ['required', 'integer', 'between:1,60'], 'people' => ['required', 'integer', 'between:1,20'], 'may_keep' => ['required', 'boolean'], 'code' => ['nullable', 'string', 'max:8'], 'sure' => ['accepted']], ['sure.accepted' => 'Tick the box when everything is true.', 'move_on.after_or_equal' => 'Choose a day from today.']);
        $this->desk->send($user, $id, ['move_on' => $input['move_on'], 'months' => (int) $input['months'], 'people' => (int) $input['people'], 'may_keep' => (bool) $input['may_keep'], 'code' => $input['code'] ?? null]);

        return redirect('/renting')->with('message', 'Sent. You can follow it here.');
    }

    public function save(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(Form::rules(), Form::says());
        Renter::query()->updateOrCreate(['user_id' => $user->id], ['form' => $input, 'used_at' => now()]);

        return back()->with('message', 'Saved. You can use it for every home.');
    }

    public function add(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $kind = $request->validate(['kind' => ['required', Rule::in(array_keys(Form::PAPER_KINDS))]])['kind'];
        $input = $request->validate(['label' => ['required', Rule::in(Form::PAPER_KINDS[$kind])], 'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']], ['file.mimes' => 'Choose a PDF or a photo.']);

        if (Paper::query()->where(['user_id' => $user->id, 'kind' => $kind])->count() >= Form::PAPERS) {
            throw ValidationException::withMessages(['file' => 'Two are enough. Nobody may ask you for more.']);
        }

        Paper::query()->create(['user_id' => $user->id, 'kind' => $kind, 'label' => $input['label'], 'file' => $this->files->store('renters', [$input['file']])[0]]);

        return back()->with('message', 'Added.');
    }

    public function open(#[CurrentUser] User $user, int $id): HttpResponse
    {
        return $this->files->open(Paper::query()->where('user_id', $user->id)->findOrFail($id)->file);
    }

    public function drop(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $paper = Paper::query()->where('user_id', $user->id)->findOrFail($id);
        $this->files->drop([$paper->file]);
        $paper->delete();

        return back()->with('message', 'Deleted.');
    }

    public function forget(#[CurrentUser] User $user): RedirectResponse
    {
        $this->desk->forget($user->id);

        return back()->with('message', 'Your form and papers are deleted. Applications you sent stay with the agent until they end.');
    }

    public function answer(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $to = $request->validate(['to' => ['required', Rule::in(['accepted', 'withdrawn'])]])['to'];
        $this->desk->answer(Application::query()->where('user_id', $user->id)->findOrFail($id), $to, $user);

        return back()->with('message', $to === 'accepted' ? 'Congratulations. The agent sends you the rental agreement.' : 'Taken back. The agent knows.');
    }

    /**
     * @param  Collection<int, Paper>  $papers
     * @return array<string, mixed>
     */
    private function form(User $user, ?Renter $renter, Collection $papers): array
    {
        return ['form' => $renter?->form, 'savedAt' => $renter?->updated_at->toIso8601String(), 'me' => ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone], 'papers' => $papers->map(fn (Paper $one): array => ['id' => $one->id, 'kind' => $one->kind, 'label' => $one->label, 'name' => $one->file['name']]), 'paperKinds' => Form::PAPER_KINDS, 'most' => Form::PAPERS, 'missing' => $renter === null ? [] : Form::missing($renter->form, $papers->countBy('kind')->all())];
    }
}
