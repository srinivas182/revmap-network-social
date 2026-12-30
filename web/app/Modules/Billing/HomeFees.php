<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Billing\Contracts\HomePrices;
use App\Platform\Features\Features;

final readonly class HomeFees implements HomePrices
{
    public function __construct(private Features $features) {}

    public function forSale(string $kind, int $value): array
    {
        if (! $this->features->enabled('billing.on')) {
            return [];
        }

        $products = Product::query()->with('prices')->where(['kind' => Kind::Listing->value, 'is_on' => true])->orderBy('position')->orderBy('id')->get();
        $all = [];

        foreach (Campaign::cases() as $campaign) {
            $product = PublishController::pick($products, $campaign, false, $kind, 'seller');
            $fee = $product?->price()?->forHome($value, $campaign);

            if ($product !== null && $fee !== null) {
                $rule = $product->rules();
                $all[] = ['key' => $campaign->value, 'name' => $product->name, 'summary' => $product->summary, 'words' => $rule->words(), 'now' => $rule->first($fee), 'full' => $rule->full($fee)];
            }
        }

        return $all;
    }
}
