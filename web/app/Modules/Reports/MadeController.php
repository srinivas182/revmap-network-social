<?php

declare(strict_types=1);

namespace App\Modules\Reports;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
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

/** Reports that people make, read again, print and share. */
final class MadeController
{
    private const DAYS = [7, 30, 90];

    public function __construct(private readonly CurrentRole $current, private readonly Writer $writer, private readonly OpenTimes $times, private readonly PlaceFinder $places, private readonly Features $features) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $agency = $this->current->get()?->agencyId;

        return Inertia::render('reports/made', [
            'mine' => Made::query()->where('user_id', $user->id)->orderByDesc('id')->limit(50)->get()->map(fn (Made $one): array => $one->card()),
            'homes' => $this->homes($user), 'periods' => self::DAYS, 'isTeam' => $this->seesAll(), 'hasTeam' => $agency !== null, 'mayPrice' => $this->features->enabled('market.range', $user),
        ]);
    }

    public function price(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        abort_unless($this->features->enabled('market.range', $user), 404);
        $input = $request->validate(['address' => ['required', 'string', 'min:3', 'max:120'], 'kind' => ['required', Rule::in(['house', 'unit', 'land'])], 'suburb' => ['required', 'string', 'max:100'], 'beds' => ['nullable', 'integer', 'between:0,20'], 'baths' => ['nullable', 'integer', 'between:0,20'], 'cars' => ['nullable', 'integer', 'between:0,20'], 'land' => ['nullable', 'integer', 'between:1,10000000'], 'leftOut' => ['array', 'max:30'], 'leftOut.*' => ['integer'], 'for' => ['nullable', 'string', 'max:80'], 'words' => ['nullable', 'string', 'max:1500']], ['suburb.required' => 'Choose the suburb from the list.', 'address.required' => 'Type the street and number.']);
        $place = $this->places->named([$input['suburb']])[$input['suburb']] ?? throw ValidationException::withMessages(['suburb' => 'Choose the suburb from the list.']);
        $whole = fn (string $key): ?int => isset($input[$key]) ? (int) $input[$key] : null;
        $sheet = $this->writer->price($user, $this->current->get()?->agencyId, ['kind' => $input['kind'], 'suburb' => $place->slug, 'beds' => $whole('beds'), 'baths' => $whole('baths'), 'cars' => $whole('cars'), 'land' => $whole('land')], $input['address'], $place->label(), $place->state, array_values(array_map(intval(...), $input['leftOut'] ?? [])), $input['for'] ?? null, $input['words'] ?? null);

        return is_string($sheet) ? throw ValidationException::withMessages(['suburb' => $sheet]) : $this->keep($user, 'price', $sheet);
    }

    public function home(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['home' => ['required', 'integer'], 'days' => ['required', Rule::in(self::DAYS)]]);
        abort_unless($this->times->mayRun($user, $this->current->get(), (int) $input['home']), 404);

        return $this->keep($user, 'home', $this->writer->home($user, $this->current->get()?->agencyId, (int) $input['home'], (int) $input['days']));
    }

    public function team(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $days = (int) $request->validate(['days' => ['required', Rule::in(self::DAYS)]])['days'];
        $agency = $this->current->get()->agencyId ?? abort(404);
        $isTeam = $this->seesAll();

        return $this->keep($user, $isTeam ? 'team' : 'me', $this->writer->team($user, $agency, $days, $isTeam ? null : [$user->id], $isTeam));
    }

    public function show(#[CurrentUser] User $user, int $id): Response
    {
        $made = $this->mine($user, $id);

        return Inertia::render('reports/one', ['report' => $made->card(), 'sheet' => $made->sheet]);
    }

    public function pdf(#[CurrentUser] User $user, Printer $printer, int $id): HttpResponse
    {
        $made = $this->mine($user, $id);

        return $printer->pdf($made->sheet, $made->title);
    }

    public function share(#[CurrentUser] User $user, Request $request, Settings $settings, int $id): RedirectResponse
    {
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $made = $this->mine($user, $id);
        abort_unless(in_array($made->kind, Made::MAY_SHARE, true), 404);
        // A new link each time, so an old one that was switched off never works again.
        $made->update($on ? ['token' => Str::random(40), 'shared_until' => now()->addDays((int) $settings->get('reports.share-days'))] : ['token' => null, 'shared_until' => null]);

        return back()->with('message', $on ? 'The link is ready.' : 'The link does not work any more.');
    }

    public function drop(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $this->mine($user, $id)->delete();

        return redirect('/reports')->with('message', 'Deleted. Its link does not work any more.');
    }

    /** Whoever has the link reads it, without an account, until it ends. */
    public function open(#[CurrentUser] ?User $user, Request $request, string $token): Response
    {
        $made = Made::query()->where('token', $token)->where('shared_until', '>', now())->first();

        if ($made !== null && $user?->id !== $made->user_id && preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|curl|wget|python|headless/i', (string) $request->userAgent()) !== 1) {
            Made::query()->whereKey($made->id)->update(['opened' => DB::raw('opened + 1'), 'opened_at' => now()]);
        }

        return Inertia::render('reports/shared', ['sheet' => $made?->sheet, 'token' => $made?->token])->withViewData(['seo' => ['title' => $made->title ?? 'This report has ended', 'description' => 'A report on Social Real Estate.', 'url' => url('/'), 'picture' => url('/share-picture.jpg'), 'list' => false, 'data' => []]]);
    }

    public function openPdf(Printer $printer, string $token): HttpResponse
    {
        $made = Made::query()->where('token', $token)->where('shared_until', '>', now())->firstOrFail();

        return $printer->pdf($made->sheet, $made->title);
    }

    /** @param array<string, mixed> $sheet */
    private function keep(User $user, string $kind, array $sheet): RedirectResponse
    {
        $made = Made::query()->create(['kind' => $kind, 'title' => mb_substr((string) $sheet['title'], 0, 200), 'user_id' => $user->id, 'agency_id' => $this->current->get()?->agencyId, 'sheet' => $sheet]);

        return redirect("/reports/{$made->id}")->with('message', 'Your report is ready.');
    }

    /** A team report goes with the role: who left the agency cannot read it any more. */
    private function mine(User $user, int $id): Made
    {
        $made = Made::query()->where('user_id', $user->id)->findOrFail($id);
        abort_if(in_array($made->kind, ['team', 'me'], true) && $made->agency_id !== $this->current->get()?->agencyId || $made->kind === 'team' && ! $this->seesAll(), 404);

        return $made;
    }

    /** @return array<int, string> */
    private function homes(User $user): array
    {
        return $this->times->sales($user, $this->current->get());
    }

    private function seesAll(): bool
    {
        return in_array($this->current->get()?->role, [Role::Agency, Role::Staff], true);
    }
}
