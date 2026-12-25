<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Models\User;
use App\Modules\Assistant\Contracts\CreditGifts;
use App\Modules\People\Contracts\PublicPeople;
use App\Platform\Audit\Audit;
use App\Platform\Events\EventRecorder;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** For everyone with an account: tell us, see where it is, and be thanked. */
final class IdeasController
{
    public function __construct(private readonly CurrentRole $current, private readonly Features $features, private readonly CreditGifts $gifts) {}

    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        $from = (string) $request->string('from')->limit(250, '');

        return Inertia::render('ideas/index', [
            'ideas' => Idea::query()->where('user_id', $user->id)->orderByDesc('id')->limit(100)->get()->map(fn (Idea $one): array => ['id' => $one->id, 'kind' => $one->kind, 'title' => $one->title, 'words' => $one->words, 'step' => $one->step->value, 'label' => $one->step->label(), 'answer' => $one->answer, 'picture' => $one->picture !== null, 'at' => $one->created_at->toIso8601String()]),
            'thanks' => Thanks::query()->where('user_id', $user->id)->orderByDesc('id')->limit(100)->get()->map(fn (Thanks $one): array => self::thanks($one, $user)),
            'steps' => array_map(fn (Step $one): array => ['key' => $one->value, 'label' => $one->label()], [Step::New, Step::Looking, Step::Planned, Step::Building, Step::Checking, Step::Live]),
            'gift' => $this->gifts->mayGive($user), 'wall' => $this->features->enabled('ideas.wall', $user), 'from' => str_starts_with($from, '/') ? $from : null,
        ]);
    }

    public function store(#[CurrentUser] User $user, Request $request, Pictures $pictures, EventRecorder $events): RedirectResponse
    {
        $input = $request->validate(['kind' => ['required', Rule::in(Idea::FROM_PEOPLE)], 'title' => ['required', 'string', 'min:4', 'max:120'], 'words' => ['required', 'string', 'min:10', 'max:4000'], 'page' => ['nullable', 'string', 'max:250'], 'picture' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp']], [
            'title.required' => 'Give it a short title.', 'title.min' => 'Give it a short title.', 'words.required' => 'Tell us a little more.', 'words.min' => 'Tell us a little more.', 'picture.max' => 'A picture can be up to 10 MB.', 'picture.mimes' => 'Only a picture can be sent.',
        ]);
        $role = $this->current->get();
        $picture = $request->file('picture');
        $kept = $picture instanceof UploadedFile ? $pictures->keep($picture) : null;
        DB::transaction(function () use ($user, $input, $role, $kept, $request, $events): void {
            $idea = Idea::query()->create(['user_id' => $user->id, 'agency_id' => $role?->agencyId, 'role' => $role?->role->value ?? 'buyer', 'kind' => $input['kind'], 'title' => trim($input['title']), 'words' => trim($input['words']), 'page' => $input['page'] ?? null, 'device' => self::device($request), 'picture' => $kept, 'stepped_at' => now()]);
            $events->record(new IdeaCame($idea->id));
        });

        return back()->with('message', $input['kind'] === 'security' ? 'Thank you. A person looks at it today.' : 'Thank you. We read every one.');
    }

    public function picture(#[CurrentUser] User $user, Pictures $pictures, int $id): HttpResponse
    {
        return $pictures->open(Idea::query()->where('user_id', $user->id)->findOrFail($id));
    }

    /** On the wall only after a yes, and off it again at any time. */
    public function wall(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['yes' => ['required', 'boolean'], 'full' => ['sometimes', 'boolean']]);
        $one = Thanks::query()->where('user_id', $user->id)->findOrFail($id);
        $one->update($input['yes'] ? ['wall' => 'yes', 'name' => Thanks::named($user, (bool) ($input['full'] ?? true)), 'seen_at' => $one->seen_at ?? now()] : ['wall' => 'no', 'name' => null, 'seen_at' => $one->seen_at ?? now()]);

        return back()->with('message', $input['yes'] ? 'Your name is on the wall. Thank you.' : 'Your name is not on the wall.');
    }

    public function seen(#[CurrentUser] User $user, int $id): JsonResponse
    {
        Thanks::query()->where('user_id', $user->id)->whereKey($id)->whereNull('seen_at')->update(['seen_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /** The app asks when it opens. The website brings it with each page. */
    public function fresh(#[CurrentUser] User $user): JsonResponse
    {
        return response()->json(['thanks' => self::unseen($user), 'wall' => $this->features->enabled('ideas.wall', $user)]);
    }

    /** Agents and community groups whose name has these words. */
    public function friends(#[CurrentUser] User $user, Request $request, PublicPeople $people): JsonResponse
    {
        $words = trim((string) $request->string('q')->limit(60, ''));

        if (mb_strlen($words) < 2) {
            return response()->json(['friends' => []]);
        }

        $agents = $people->agents($people->findAgents($words, 6));
        $agencies = $people->agencies(array_values(array_unique(array_filter(array_column($agents, 'agencyId')))));
        $found = array_map(fn (array $one): array => ['kind' => 'agent', 'id' => $one['id'], 'name' => $one['name'], 'detail' => $agencies[$one['agencyId'] ?? 0]['name'] ?? 'Independent agent'], array_values($agents));

        foreach ($people->findGroups($words, 4) as $id => $name) {
            $found[] = ['kind' => 'group', 'id' => $id, 'name' => $name, 'detail' => 'Community group'];
        }

        return response()->json(['friends' => array_values(array_filter($found, fn (array $one): bool => $one['id'] !== $user->id))]);
    }

    public function give(#[CurrentUser] User $user, Request $request, PublicPeople $people, Audit $audit): RedirectResponse
    {
        $input = $request->validate(['kind' => ['required', Rule::in(['agent', 'group'])], 'id' => ['required', 'integer'], 'name' => ['required', 'string', 'max:160'], 'credits' => ['required', 'integer', 'min:1', 'max:'.max(1, $this->gifts->mayGive($user))]], ['id.required' => 'Choose who gets them.', 'credits.max' => 'You do not have that many.']);
        $id = (int) $input['id'];
        $agent = $input['kind'] === 'agent' ? ($people->agents([$id])[$id] ?? null) : null;
        // The name on the screen must still be the name of this group, so nobody gives to a number.
        $name = $agent['name'] ?? ($input['kind'] === 'group' ? ($people->findGroups($input['name'], 20)[$id] ?? null) : null);
        $to = $name === null || $id === $user->id ? null : User::query()->whereKey($id)->first();
        $to === null && throw ValidationException::withMessages(['id' => 'We cannot find them. Please choose again.']);
        $this->gifts->pass($user, $to, $agent['agencyId'] ?? null, (int) $input['credits'], (string) $name) || throw ValidationException::withMessages(['credits' => 'You do not have that many.']);
        $audit->record('credits.given', "user:{$id}", after: ['credits' => (int) $input['credits']]);

        return back()->with('message', "{$name} has your ".($input['credits'] === 1 ? 'credit' : 'credits').'.');
    }

    /** @return array<string, mixed>|null the oldest thank-you this person has not seen */
    public static function unseen(User $user): ?array
    {
        $one = Thanks::query()->where('user_id', $user->id)->whereNull('seen_at')->orderBy('id')->first();

        return $one === null ? null : self::thanks($one, $user);
    }

    /** @return array<string, mixed> */
    private static function thanks(Thanks $one, User $user): array
    {
        return ['id' => $one->id, 'token' => $one->token, 'credits' => $one->credits, 'message' => $one->message, 'on' => $one->live_on->toDateString(), 'wall' => $one->wall, 'name' => $one->name, 'full' => Thanks::named($user, true), 'short' => Thanks::named($user, false)];
    }

    /** Which phone or browser, so we can find a fault. Never more than that. */
    private static function device(Request $request): string
    {
        $agent = (string) $request->userAgent();
        $on = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone', str_contains($agent, 'iPad') => 'iPad', str_contains($agent, 'Android') => 'Android', str_contains($agent, 'Mac OS') => 'Mac', str_contains($agent, 'Windows') => 'Windows', default => 'Other',
        };
        $with = match (true) {
            $request->is('api/*') => 'our app', str_contains($agent, 'Edg/') => 'Edge', str_contains($agent, 'Firefox/') => 'Firefox', str_contains($agent, 'Chrome/') => 'Chrome', str_contains($agent, 'Safari/') => 'Safari', default => 'a browser',
        };

        return "{$on}, {$with}";
    }
}
