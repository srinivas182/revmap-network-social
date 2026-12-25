<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\RentHomes;
use App\Platform\Audit\Audit;
use App\Platform\Roles\CurrentRole;
use App\Platform\Settings\Settings;
use App\Platform\Support\SafeFiles;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** For the people who let homes. In the order they came: no score, and no advice whom to choose. */
final class ManagerController
{
    public const REASONS = ['Another application was accepted', 'The move-in day does not fit', 'We could not check what was in the form', 'The rent is high for the income shown', 'More people than the home can hold', 'The owner took the home off the market'];

    public function __construct(private readonly CurrentRole $current, private readonly OpenTimes $homes, private readonly Desk $desk, private readonly SafeFiles $files, private readonly RentHomes $rents, private readonly Settings $settings) {}

    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        $mine = $this->rents->of($user, $this->current->get());
        $all = Application::query()->whereIn('listing_id', array_keys($mine))->orderBy('id')->get();
        $only = $request->integer('home');
        $counts = $all->countBy('listing_id');

        return Inertia::render('rentals/manage', [
            'homes' => array_map(fn (int $id, array $one): array => ['id' => $id, ...$one, 'open' => $all->where('listing_id', $id)->filter(fn (Application $a): bool => $a->isOpen())->count(), 'all' => (int) ($counts[$id] ?? 0)], array_keys($mine), $mine), 'home' => isset($mine[$only]) ? $only : null,
            'applications' => $all->when(isset($mine[$only]), fn ($some) => $some->where('listing_id', $only))->filter(fn (Application $one): bool => $one->isOpen() || $one->decided_at?->gt(now()->subDays(60)) === true)->values()->map(fn (Application $one): array => [...$this->card($one), 'address' => $mine[$one->listing_id]['address']]),
            'numbers' => ['open' => $all->filter(fn (Application $one): bool => $one->isOpen())->count(), 'new' => $all->where('status', 'sent')->count(), 'offered' => $all->where('status', 'offered')->count(), 'late' => $all->where('status', 'sent')->filter(fn (Application $one): bool => $one->created_at->lt(now()->subDays(2)))->count()],
        ]);
    }

    public function show(#[CurrentUser] User $user, int $id): Response
    {
        $one = $this->mine($user, $id);

        // The renter sees that someone reads it, and when.
        $one->status === 'sent' && $this->desk->move($one, 'reading', null, $user);
        $one->refresh()->load(['steps', 'references']);
        $home = $this->homes->home($one->listing_id);
        $others = $one->group_id === null ? collect() : Application::query()->where('group_id', $one->group_id)->whereKeyNot($one->id)->get();

        return Inertia::render('rentals/one', [
            'application' => [...$this->card($one), 'form' => $one->form, 'papers' => array_map(fn (array $paper): array => ['kind' => $paper['kind'], 'label' => $paper['label'], 'name' => $paper['file']['name']], $one->papers ?? []), 'reason' => $one->reason, 'mayKeep' => $one->may_keep],
            'home' => ['id' => $one->listing_id, 'address' => $home->fullAddress ?? '', 'price' => $home->price ?? ''], 'together' => $others->map($this->card(...)), 'reasons' => self::REASONS, 'deleteDays' => (int) $this->settings->get('rentals.delete-days'),
            'references' => $one->references->map(fn (Reference $r): array => ['id' => $r->id, 'kind' => $r->kind, 'name' => $r->who['name'], 'email' => $r->who['email'], 'askedAt' => $r->created_at->toIso8601String(), 'answeredAt' => $r->answered_at?->toIso8601String(), 'answers' => $r->answers === null ? null : array_map(fn (string $key, string $answer): array => ['ask' => Reference::ASKS[$r->kind][$key][0] ?? $key, 'answer' => $answer], array_keys($r->answers), $r->answers)]),
            'steps' => $one->steps->map(fn (Step $step): array => ['step' => $step->step, 'words' => $step->words, 'at' => $step->at->toIso8601String()]),
        ]);
    }

    public function move(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['to' => ['required', Rule::in(['reading', 'short', 'offered', 'declined'])], 'reason' => ['nullable', 'required_if:to,declined', Rule::in(self::REASONS)]], ['reason.required_if' => 'Choose a reason. The person reads it.']);
        $one = $this->mine($user, $id);
        $this->desk->move($one, $input['to'], $input['reason'] ?? null, $user);

        // People who applied together get one answer.
        foreach ($one->group_id === null ? [] : Application::query()->where('group_id', $one->group_id)->whereKeyNot($one->id)->whereIn('status', Application::OPEN)->where('status', '<>', $input['to'])->get() as $other) {
            $this->desk->move($other, $input['to'], $input['reason'] ?? null, $user);
        }

        return back()->with('message', "{$one->name()} knows.");
    }

    public function references(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $chosen = $request->validate(['who' => ['required', 'array', 'min:1', 'max:6'], 'who.*' => ['string', 'regex:/^(homes|people)\.\d$/']])['who'];
        $one = $this->mine($user, $id);
        abort_unless($one->isOpen(), 409);
        $sent = $this->desk->askAbout($one, array_values($chosen), $user);

        return back()->with('message', $sent === 0 ? 'They were asked already, or gave no email.' : ($sent === 1 ? 'One person is asked.' : "{$sent} people are asked."));
    }

    public function paper(#[CurrentUser] User $user, Audit $audit, int $id, int $at): HttpResponse
    {
        $paper = $this->mine($user, $id)->papers[$at] ?? abort(404);
        $audit->record('rental.paper-opened', "rental:{$id}", after: ['paper' => $paper['label']]);

        return $this->files->open($paper['file']);
    }

    /** @return array<string, mixed> */
    private function card(Application $one): array
    {
        return ['id' => $one->id, 'listing' => $one->listing_id, 'name' => $one->wiped_at === null ? $one->name() : 'Deleted', 'status' => $one->status, 'isOpen' => $one->isOpen(), 'moveOn' => $one->move_on->toDateString(), 'months' => $one->months, 'people' => $one->people, 'papers' => count($one->papers ?? []), 'group' => $one->group_id, 'at' => $one->created_at->toIso8601String(), 'wiped' => $one->wiped_at !== null];
    }

    private function mine(User $user, int $id): Application
    {
        $one = Application::query()->findOrFail($id);
        abort_unless($this->homes->mayRun($user, $this->current->get(), $one->listing_id), 404);

        return $one;
    }
}
