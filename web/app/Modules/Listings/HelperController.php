<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\Listings\Contracts\HomeViews;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** How a home does, what to do next, and words for a post. An agent copies them; nothing is posted from here. */
final class HelperController
{
    private const POST = 'You write one social media post for an Australian real estate agent about one home. Use only the facts given; never invent a feature, view, school, distance, price, return or legal claim. Do not describe who should live there, and do not say what it is worth. No hashtags, no link, no more than one emoji. Plain, warm English. Output only the post. ';

    public const PLACES = ['facebook' => ['Facebook', 'At most 70 words in 2 short paragraphs. End with a friendly question.', 70], 'instagram' => ['Instagram', 'At most 45 words. The first line must make someone stop.', 45], 'text' => ['Text message', 'At most 30 words, as an agent writes to someone they know.', 30]];

    private const SUM = 'You help an Australian real estate agent see how one home does. Use only the facts given. Never invent a reason, never say what the home is worth, never advise on the price itself, never judge a person. Write 3 short lines, each on its own line: what goes well, what does not, and the one next step that helps most. No list marks. Plain English.';

    public function __construct(private readonly CurrentRole $current, private readonly AiDesk $desk, private readonly LeadFacts $leads, private readonly HomeLists $lists, private readonly PublicHomes $homes, private readonly Features $features) {}

    public function show(#[CurrentUser] User $user, int $id): JsonResponse
    {
        $home = $this->find($user, $id);
        $now = $this->leads->ofHome($home->id);

        return response()->json([
            'path' => ($page = $this->homes->page($home->id)) === null ? null : "/property/{$page['slug']}", 'days' => $this->days($home), 'saves' => $this->lists->saves($home->id), 'people' => app(HomeViews::class)->between($home->id, CarbonImmutable::today()->subDays(6), CarbonImmutable::today())['people'], ...$now, 'live' => in_array($home->status->value, Status::live(), true), 'ideas' => $this->ideas($home, $now),
            'weeks' => array_map(fn (int $ago): array => ['at' => $week = now()->subWeeks($ago)->startOfWeek()->toDateString(), 'total' => $now['weeks'][$week] ?? 0], range(7, 0)), 'ai' => $this->desk->offer($user, $this->current->get()?->agencyId),
        ]);
    }

    public function sum(#[CurrentUser] User $user, int $id): JsonResponse
    {
        $home = $this->find($user, $id);
        $now = $this->leads->ofHome($home->id);
        $facts = [$this->facts($home), 'Days on the market: '.($this->days($home) ?? 'not known').'.', "Questions: {$now['all']} in all, {$now['week']} in the last 7 days, {$now['waiting']} still wait for an answer.", "Visits: {$now['booked']} people booked, {$now['came']} came, {$now['liked']} said they like it.", "Saved by {$this->lists->saves($home->id)} people.", 'Possible next steps: '.(implode(' ', array_column($this->ideas($home, $now), 'title')) ?: 'none').'.'];
        $reply = $this->desk->ask($user, $this->current->get()?->agencyId, Task::HomeSummary, self::SUM, implode("\n", $facts), 90);

        return response()->json(['text' => $reply->text === null ? null : trim($reply->text), 'left' => $reply->left, 'problem' => $reply->problem()]);
    }

    public function post(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $home = $this->find($user, $id);
        $where = $request->validate(['where' => ['required', Rule::in(array_keys(self::PLACES))]])['where'];
        [, $how, $words] = self::PLACES[$where];
        $reply = $this->desk->ask($user, $this->current->get()?->agencyId, Task::PostDraft, self::POST.$how, $this->facts($home), $words);

        return response()->json(['text' => trim($reply->text ?? $this->plain($home, $where)), 'byAi' => $reply->text !== null, 'left' => $reply->left, 'problem' => $reply->state === 'off' ? null : $reply->problem()]);
    }

    private function find(User $user, int $id): Listing
    {
        return Listing::query()->ownedBy($user, $this->current->get())->with(['media', 'visits'])->whereKey($id)->firstOrFail();
    }

    private function days(Listing $home): ?int
    {
        return $home->published_at === null ? null : (int) $home->published_at->diffInDays(now());
    }

    /**
     * Plain rules, the most useful first. Each one opens the page where it can be done.
     *
     * @param  array{all: int, week: int, waiting: int, booked: int, came: int, liked: int, weeks: array<string, int>}  $now
     * @return list<array{title: string, detail: string, action: string, href: string}>
     */
    private function ideas(Listing $home, array $now): array
    {
        $photos = $home->media->where('kind', 'photo')->where('status', 'ready')->count();
        $edit = $home->fromCrm() ? null : "/listings/{$home->id}/edit?step=";
        $ideas = [];
        $add = function (bool $when, string $title, string $detail, string $action, ?string $href) use (&$ideas): void {
            $when && $href !== null && $ideas[] = ['title' => $title, 'detail' => $detail, 'action' => $action, 'href' => $href];
        };

        if (! in_array($home->status->value, Status::live(), true)) {
            return [];
        }

        $add($now['waiting'] > 0, "Answer {$now['waiting']} ".Str::plural('person', $now['waiting']).'.', 'They asked about this home and wait for you.', 'Open', '/leads');
        $add(! $home->fromCrm() && $this->features->enabled('inspections.on', request()->user()) && $home->visits->every(fn (Visit $one): bool => $one->ends_at->isPast()), 'Add an open time.', 'No time is listed, so people have to ask.', 'Add', '/inspections');
        $add($photos < 6, 'Add photos. There '.($photos === 1 ? 'is 1' : "are {$photos}").'.', 'People look at the photos first.', 'Add', $edit === null ? null : "{$edit}photos");
        $add($home->media->where('kind', 'floorplan')->isEmpty() && $photos > 0, 'Add a floor plan.', 'It answers questions about the rooms before they are asked.', 'Add', $edit === null ? null : "{$edit}photos");
        $add(mb_strlen((string) $home->description) < 200, 'Write a longer description.', 'It says little about the home now.', 'Write', $edit === null ? null : "{$edit}words");
        $add(($this->days($home) ?? 0) >= 30 && $now['week'] === 0, 'Change the first photo and the headline.', 'It is here for a month, and nobody asked this week.', 'Change', $edit === null ? null : "{$edit}photos");

        return array_slice($ideas, 0, 4);
    }

    /** Only what the public page shows. A hidden address or price never leaves the office in a post. */
    private function facts(Listing $home): string
    {
        return implode("\n", array_filter([
            'Kind: '.($home->category ?? $home->kind->label()).($home->is_rental ? ', for rent' : ', for sale'), 'Place: '.($home->show_address ? $home->address() : trim("{$home->suburb} {$home->state}")), "Price: {$home->priceLabel()}",
            $home->beds === null ? null : "Bedrooms: {$home->beds}", $home->baths === null ? null : "Bathrooms: {$home->baths}", $home->cars === null ? null : "Car spaces: {$home->cars}", $home->land_m2 === null ? null : 'Land: '.number_format($home->land_m2).' square metres',
            $home->features === [] ? null : 'Features: '.implode(', ', $home->features), $home->headline === null ? null : "Headline: {$home->headline}",
            ($seen = $home->media()->where(['kind' => 'photo', 'status' => 'ready'])->where('by_ai', false)->whereNotNull('caption')->orderBy('position')->limit(12)->get()->map(fn (Media $one): string => trim("{$one->room}: {$one->caption}", ': '))->all()) === [] ? null : "What the agent wrote under the photos:\n".implode("\n", $seen),
        ]));
    }

    private function plain(Listing $home, string $where): string
    {
        $rooms = implode(', ', array_filter([$home->beds ? "{$home->beds} ".Str::plural('bedroom', $home->beds) : null, $home->baths ? "{$home->baths} ".Str::plural('bathroom', $home->baths) : null, $home->cars ? "{$home->cars} car ".Str::plural('space', $home->cars) : null]));
        $what = ($home->is_rental ? 'For rent' : 'For sale').' in '.($home->suburb ?? 'your area');

        return match ($where) {
            'text' => "Hi, I have a home {$this->lower($what)} that you may like. ".($rooms === '' ? '' : "{$rooms}. ").'Do you want to see it?',
            'instagram' => implode("\n", array_filter([$what, $rooms, $home->priceLabel()])),
            default => implode("\n\n", array_filter([$home->headline ?? $what, implode('. ', array_filter([$what, $rooms, $home->features === [] ? null : implode(', ', array_slice($home->features, 0, 4)), $home->priceLabel()])).'.', 'Do you know someone who would like to see it?'])),
        };
    }

    private function lower(string $words): string
    {
        return Str::lcfirst($words);
    }
}
