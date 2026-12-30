<?php

declare(strict_types=1);

namespace App\Modules\Market;

use App\Models\User;
use App\Modules\Market\Contracts\PriceRange;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** Anyone can ask what homes like theirs sold for. */
final class RangeController
{
    /** A person keeps their own homes here, and not a list of a whole street. */
    private const MOST_HOMES = 10;

    public function __construct(private readonly PriceRange $range, private readonly Accuracy $accuracy, private readonly PlaceFinder $places, private readonly Features $features) {}

    public function index(#[CurrentUser] ?User $user, Request $request): Response
    {
        $homes = $user === null ? [] : DB::table('market_homes')->where('user_id', $user->id)->orderByDesc('id')->get()->map(function (stdClass $one): array {
            $facts = json_decode($one->facts, true);

            return ['id' => $one->id, 'name' => $one->name, 'facts' => $facts, 'leftOut' => json_decode($one->left_out, true), 'suburb' => ($this->places->named([$facts['suburb']])[$facts['suburb']] ?? null)?->label()];
        })->all();

        $slug = (string) $request->string('suburb')->limit(100, '');
        $at = $slug === '' ? null : ($this->places->named([$slug])[$slug] ?? null);

        return Inertia::render('market/range', ['kinds' => Sale::KINDS, 'homes' => $homes, 'signedIn' => $user !== null, 'at' => $at === null ? null : ['slug' => $slug, 'label' => $at->label()], 'tests' => array_values($this->accuracy->now()), 'sellers' => $this->features->enabled('module.sellers', $user)])->withViewData(self::seo('What homes like yours sold for', 'A price range from real sales, with every sale it used.', '/price-range'));
    }

    public function ask(Request $request, FactsInput $facts): JsonResponse
    {
        $input = $facts->read($request);

        return response()->json($this->range->ask($input['facts'], $input['place']->state, $input['leftOut']) + ['place' => $input['place']->label()]);
    }

    public function how(): Response
    {
        return Inertia::render('market/how', ['tests' => array_values($this->accuracy->now()), 'least' => (int) app(Settings::class)->get('market.least-sales'), 'months' => (int) app(Settings::class)->get('market.months'), 'close' => (int) app(Settings::class)->get('market.least-close'),
            'sources' => Load::query()->where('status', 'ready')->orderByDesc('id')->get()->unique(fn (Load $one): string => "{$one->publisher}|{$one->what}|{$one->kind}")->map(fn (Load $one): array => [...$one->credit(), 'state' => $one->state, 'what' => $one->what === 'sales' ? 'Sales' : (['house' => 'House prices', 'unit' => 'Unit prices', 'land' => 'Land prices', 'rent-house' => 'House rents', 'rent-unit' => 'Unit rents'][$one->kind] ?? 'Prices')])->values()])->withViewData(self::seo('How good our price ranges are', 'We try them on homes that sold, and show the result.', '/price-range/how'));
    }

    public function save(#[CurrentUser] User $user, Request $request, FactsInput $facts, ?int $id = null): RedirectResponse
    {
        $input = $facts->read($request);
        $mine = DB::table('market_homes')->where('user_id', $user->id);

        if ($id === null && (clone $mine)->count() >= self::MOST_HOMES) {
            throw ValidationException::withMessages(['address' => 'You can keep '.self::MOST_HOMES.' homes. Take one away first.']);
        }

        $row = ['name' => $input['address'] ?? $input['place']->label(), 'facts' => json_encode($input['facts']), 'left_out' => json_encode($input['leftOut']), 'updated_at' => now()];
        $id === null ? DB::table('market_homes')->insert([...$row, 'user_id' => $user->id, 'created_at' => now()]) : abort_if($mine->where('id', $id)->update($row) === 0, 404);

        return back()->with('message', 'Kept. Only you see it.');
    }

    public function drop(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        DB::table('market_homes')->where(['user_id' => $user->id, 'id' => $id])->delete();

        return back()->with('message', 'Taken away.');
    }

    /** Someone says that one of the sales is not right. */
    public function doubt(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $words = $request->validate(['words' => ['required', 'string', 'min:5', 'max:500']])['words'];
        Sale::query()->findOrFail($id);

        if (DB::table('market_doubts')->where(['sale_id' => $id, 'user_id' => $user->id])->whereNull('decided_at')->doesntExist()) {
            DB::table('market_doubts')->insert(['sale_id' => $id, 'user_id' => $user->id, 'words' => $words, 'created_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }

    /** @return array{seo: array<string, mixed>} */
    private static function seo(string $title, string $words, string $path): array
    {
        return ['seo' => ['title' => $title, 'description' => $words, 'url' => url($path), 'picture' => url('/share-picture.jpg'), 'list' => true, 'data' => []]];
    }
}
