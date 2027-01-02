<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Boosts\Contracts\BoostPrice;
use App\Modules\Listings\Contracts\Kind as HomeKind;
use App\Platform\Features\Features;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/** What a package costs, before there is a listing. The agent shows it to the owner and gets a yes (Wes, 31 December 2026). */
final class EstimateController
{
    public function __invoke(#[CurrentUser] User $user, Request $request, Features $features): Response
    {
        $kind = HomeKind::tryFrom((string) $request->string('kind')) ?? HomeKind::Residential;
        $isRental = $request->string('for')->toString() === 'rent';
        $value = (int) preg_replace('/\D/', '', (string) $request->string('value')->limit(14, ''));
        $value = $value >= 1 && $value <= 2_000_000_000 ? $value : null;
        $products = Product::query()->with('prices')->where(['kind' => Kind::Listing->value, 'is_on' => true])->orderBy('position')->orderBy('id')->get()->filter(fn (Product $one): bool => $one->price() !== null);
        $sides = ['agent' => $this->side($products, $isRental, $kind, $value, 'agent')];

        // A rental has no seller who pays.
        if (! $isRental && $features->enabled('module.sellers', $user)) {
            $sides['seller'] = $this->side($products, false, $kind, $value, 'seller');
        }

        return Inertia::render('billing/estimate', [
            'kinds' => array_map(fn (HomeKind $one): array => ['value' => $one->value, 'label' => $one->label()], HomeKind::cases()),
            // Only a home for sale has a bonus that an agent can raise.
            'boost' => $isRental ? null : app(BoostPrice::class)->now(),
            'asked' => ['kind' => $kind->value, 'for' => $isRental ? 'rent' : 'sale', 'value' => $value], 'sides' => $sides, 'months' => app(Again::class)->months(), 'agent' => $user->name,
        ]);
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return list<array{key: string, name: string, summary: string|null, points: list<string>, words: string, now: int|null, full: int|null}>
     */
    private function side(Collection $products, bool $isRental, HomeKind $kind, ?int $value, string $for): array
    {
        $all = [];

        foreach (Campaign::cases() as $campaign) {
            $product = PublishController::pick($products, $campaign, $isRental, $kind->value, $for);
            $fee = $product === null || $value === null ? null : $product->price()?->forHome($value, $campaign);
            $product === null || $all[] = ['key' => $campaign->value, 'name' => $product->name, 'summary' => $product->summary, 'points' => $product->points, 'words' => $product->rules()->words(), 'now' => $fee === null ? null : $product->rules()->first($fee), 'full' => $fee === null ? null : $product->rules()->full($fee)];
        }

        return $all;
    }
}
