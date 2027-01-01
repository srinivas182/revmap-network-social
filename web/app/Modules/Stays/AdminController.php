<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Platform\Audit\Audit;
use App\Platform\Support\SafeFiles;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** For SRE: a look at each home before guests see it, and the words that owners and guests agree to. */
final class AdminController
{
    public function index(): Response
    {
        $counts = Stay::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $stays = Stay::query()->with(['user:id,name', 'photos'])->where('status', '<>', 'draft')->orderByRaw("case when status = 'waiting' or next_links is not null then 0 else 1 end")->orderBy('sent_at')->limit(200)->get();

        return Inertia::render('stays/admin', [
            'numbers' => ['waiting' => (int) ($counts['waiting'] ?? 0), 'live' => (int) ($counts['live'] ?? 0), 'drafts' => (int) ($counts['draft'] ?? 0), 'links' => Stay::query()->whereNotNull('next_links')->count(), 'hosts' => Stay::query()->distinct()->count('user_id')],
            'stays' => $stays->map(fn (Stay $one): array => ['id' => $one->id, 'name' => $one->name(), 'place' => "{$one->suburb} {$one->state}", 'host' => $one->user->name, 'status' => $one->status, 'newLink' => $one->next_links !== null, 'photo' => $one->photos->first()?->url('s'), 'at' => ($one->sent_at ?? $one->created_at)->toIso8601String()])->values(),
            'reports' => Report::query()->with(['stay', 'review'])->whereNull('done_at')->orderBy('id')->limit(100)->get()->map(fn (Report $one): array => ['id' => $one->id, 'why' => $one->reason(), 'review' => $one->review === null ? null : ['stars' => $one->review->stars, 'words' => $one->review->words], 'words' => $one->words, 'stay' => $one->stay->name(), 'stayId' => $one->stay_id, 'at' => $one->created_at->toIso8601String()])->values(),
            'whyOff' => Review::WHY, 'terms' => ['owner' => Terms::now('owner'), 'guest' => Terms::now('guest')],
        ]);
    }

    public function show(#[CurrentUser] User $user, int $id): Response
    {
        $stay = Stay::query()->with(['photos', 'user'])->where('status', '<>', 'draft')->findOrFail($id);
        $agreed = Agreement::query()->where('stay_id', $stay->id)->latest('id')->first();
        $same = Stay::query()->where('id', '<>', $stay->id)->where('user_id', '<>', $stay->user_id)->where('status', '<>', 'draft')->where('postcode', $stay->postcode)->whereRaw('lower(street) = ? and lower(street_number) = ? and lower(coalesce(unit, \'\')) = ?', [Str::lower((string) $stay->street), Str::lower((string) $stay->street_number), Str::lower((string) $stay->unit)])->exists();
        $sites = array_filter([$stay->site_link, $stay->pay_link]);
        $used = $sites !== [] && Stay::query()->where('user_id', '<>', $stay->user_id)->where(fn ($query) => $query->whereIn('site_link', $sites)->orWhereIn('pay_link', $sites))->exists();

        return Inertia::render('stays/check', [
            'stay' => ['id' => $stay->id, 'name' => $stay->name(), 'slug' => $stay->slug, 'status' => $stay->status, 'address' => $stay->address(), 'nextLinks' => $stay->next_links, 'reason' => $stay->reason, 'rightWords' => Lists::RIGHTS[$stay->right] ?? null, 'paysWords' => Lists::PAYS[$stay->pays] ?? null, 'cancelWords' => $stay->cancel === 'own' ? $stay->cancel_words : (Lists::CANCEL[$stay->cancel] ?? null), 'needsNumber' => $stay->needsNumber(), ...$stay->only(['about', 'kind', 'guests', 'bedrooms', 'beds', 'baths', 'features', 'prices', 'cleaning', 'bond', 'part', 'site_link', 'pay_link', 'registration', 'house_rules'])],
            'photos' => $stay->photos->map->view()->values(), 'papers' => array_column($stay->proof, 'name'),
            'host' => ['name' => $stay->user->name, 'email' => $stay->user->email, 'since' => $stay->user->created_at->toIso8601String(), 'others' => Stay::query()->where('user_id', $stay->user_id)->where('id', '<>', $stay->id)->where('status', 'live')->count()],
            'agreed' => $agreed === null ? null : ['name' => $agreed->name, 'version' => $agreed->version, 'at' => $agreed->created_at->toIso8601String()],
            'doubts' => array_values(array_filter([$same ? 'Another member has a stay at the same address.' : null, $used ? 'Another member uses the same link for bookings.' : null, $agreed !== null && Str::lower($agreed->name) !== Str::lower($stay->user->name) ? "Agreed as {$agreed->name}, and the account says {$stay->user->name}." : null, $stay->user->created_at->isAfter(now()->subDays(2)) ? 'This account is new.' : null])),
            'isMine' => $stay->user_id === $user->id,
        ]);
    }

    public function paper(SafeFiles $files, Audit $audit, int $id, int $at): HttpResponse
    {
        $stay = Stay::query()->findOrFail($id);
        $audit->record('stay.paper-opened', "stay:{$stay->id}");

        return $files->open($stay->proof[$at] ?? abort(404));
    }

    public function decide(#[CurrentUser] User $user, Request $request, Desk $desk, int $id): RedirectResponse
    {
        $input = $request->validate(['ok' => ['required', 'boolean'], 'links' => ['sometimes', 'boolean'], 'reason' => ['required_if:ok,false', 'nullable', 'string', 'min:5', 'max:300']], ['reason.required_if' => 'Tell them what we need.']);
        $stay = Stay::query()->findOrFail($id);
        ($input['links'] ?? false) ? $desk->decideLinks($user, $stay, (bool) $input['ok'], $input['reason'] ?? null) : $desk->decide($user, $stay, (bool) $input['ok'], $input['reason'] ?? null);

        return redirect('/admin/stays')->with('message', 'Saved. The owner hears from us.');
    }

    /** A report was read. The home stays, or a person takes it off the site. */
    public function reportDone(#[CurrentUser] User $user, Request $request, Desk $desk, Reviews $reviews, int $id): RedirectResponse
    {
        $about = Report::query()->with('review.trip.stay.user')->whereNull('done_at')->whereNotNull('review_id')->find($id);

        if ($about?->review !== null) {
            $input = $request->validate(['off' => ['required', 'boolean'], 'reason' => ['required_if:off,true', 'nullable', Rule::in(array_keys(Review::WHY))]], ['reason.*' => 'Choose one of the four reasons. A bad review is none.']);
            $input['off'] && $reviews->takeOff($user, $about->review, (string) $input['reason']);
            Report::query()->where('review_id', $about->review_id)->whereNull('done_at')->update(['done_at' => now(), 'done_by' => $user->id]);

            return back()->with('message', $input['off'] ? 'The review is off the site.' : 'Done. The review stays.');
        }

        $input = $request->validate(['off' => ['required', 'boolean'], 'reason' => ['required_if:off,true', 'nullable', 'string', 'min:5', 'max:300']], ['reason.required_if' => 'Tell the owner why.']);
        $report = Report::query()->with('stay')->whereNull('done_at')->findOrFail($id);
        $input['off'] && $desk->takeOff($user, $report->stay, (string) $input['reason']);
        $report->update(['done_at' => now(), 'done_by' => $user->id]);

        return back()->with('message', $input['off'] ? 'The stay is off the site. The owner hears why.' : 'Done. The stay stays.');
    }

    /** New words are a new version. Who agreed before keeps the words of that day. */
    public function terms(#[CurrentUser] User $user, Request $request, Audit $audit): RedirectResponse
    {
        $input = $request->validate(['reader' => ['required', Rule::in(['owner', 'guest'])], 'points' => ['required', 'array', 'min:3', 'max:20'], 'points.*' => ['required', 'string', 'min:10', 'max:600']], ['points.*.min' => 'Write a whole sentence.', 'points.*.required' => 'Write a sentence, or take this line away.']);
        $now = Terms::now($input['reader']);

        if ($now['points'] === array_values($input['points'])) {
            return back()->with('message', 'Nothing changed.');
        }

        Terms::query()->create(['reader' => $input['reader'], 'version' => $now['version'] + 1, 'points' => array_values($input['points']), 'user_id' => $user->id]);
        $audit->record('stay.terms-changed', "terms:{$input['reader']}", before: ['points' => $now['points']], after: ['points' => array_values($input['points'])]);

        return back()->with('message', 'Saved as version '.($now['version'] + 1).'.');
    }
}
