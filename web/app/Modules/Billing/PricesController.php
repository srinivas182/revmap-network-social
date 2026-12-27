<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Platform\Settings\Settings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** One public page with every price. Nobody has to ask, and nobody is told another price. */
final class PricesController
{
    public function __invoke(Request $request, PublicPrices $prices, Settings $settings): Response
    {
        $number = fn (string $key, int $usual): int => min(100_000_000, max(1, (int) preg_replace('/\D/', '', (string) $request->string($key)->limit(12, '')) ?: $usual));
        $postcode = preg_match('/^\d{4}$/', (string) $request->string('postcode')) === 1 ? (string) $request->string('postcode') : '3220';
        [$price, $rent] = [$number('price', 750_000), $number('rent', 650)];

        return Inertia::render('site/prices', [
            'price' => $price, 'rent' => $rent, 'postcode' => $postcode,
            'months' => (int) $settings->get('billing.owner-months'), 'packages' => $prices->packages($price, $rent), 'spots' => $prices->spots($postcode), 'packs' => $prices->packs(),
        ])->withViewData(['seo' => ['title' => 'Prices', 'description' => 'What it costs to list a home or show a local advert on Social Real Estate. Type a price and see the whole fee, with GST.', 'url' => url('/prices'), 'picture' => url('/share-picture.jpg'), 'list' => true, 'data' => []]]);
    }
}
