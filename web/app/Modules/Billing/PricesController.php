<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Billing\Contracts\Till;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** One public page with every price. Nobody has to ask, and nobody is told another price. */
final class PricesController
{
    public function __invoke(Request $request, Till $till): Response
    {
        $number = fn (string $key, int $usual): int => min(100_000_000, max(1, (int) preg_replace('/\D/', '', (string) $request->string($key)->limit(12, '')) ?: $usual));
        $postcode = preg_match('/^\d{4}$/', (string) $request->string('postcode')) === 1 ? (string) $request->string('postcode') : '3220';
        [$price, $rent] = [$number('price', 750_000), $number('rent', 650)];

        return Inertia::render('site/prices', [
            'price' => $price, 'rent' => $rent, 'postcode' => $postcode,
            'packages' => array_values(array_filter(array_map(function (array $one) use ($till, $price, $rent): ?array {
                $rule = Rule::from($one['rule']);
                $fee = $rule->campaign === null || ! $rule->fits($rule->campaign->isRental(), 'residential') ? null : $till->price($one['id'], $rule->campaign->isRental() ? $rent : $price);

                return $fee === null ? null : ['id' => $one['id'], 'name' => $one['name'], 'summary' => $one['summary'], 'points' => $one['points'], 'words' => $one['words'], 'rental' => $rule->campaign->isRental(), 'credits' => $rule->credits, 'now' => $rule->first($fee), 'full' => $rule->full($fee)];
            }, $till->shelf('listing')))),
            'spots' => array_map(fn (array $one): array => ['name' => $one['name'], 'days' => (int) $one['rule']['days'], 'price' => $till->price($one['id'], postcode: $postcode)], $till->shelf('advert')),
            'packs' => array_map(fn (array $one): array => ['name' => $one['name'], 'price' => $one['from']], $till->shelf('credits')),
        ])->withViewData(['seo' => ['title' => 'Prices', 'description' => 'What it costs to list a home or show a local advert on Social Real Estate. Type a price and see the whole fee, with GST.', 'url' => url('/prices'), 'picture' => url('/brand/logo.webp'), 'list' => true, 'data' => []]]);
    }
}
