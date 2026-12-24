<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Contracts\SpotPrices;
use App\Platform\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdvertPrices implements SpotPrices
{
    public function __construct(private readonly Audit $audit) {}

    public function now(): array
    {
        $found = [];

        foreach (Product::query()->with('prices')->where('kind', Kind::Advert->value)->get() as $product) {
            $rows = collect($product->price()->rows ?? []);
            $found[(int) $product->rules()->spot] = ['all' => $rows->first(fn (array $one): bool => ($one['postcode'] ?? null) === null)['amount'] ?? null, 'by' => $rows->filter(fn (array $one): bool => ($one['postcode'] ?? null) !== null)->mapWithKeys(fn (array $one): array => [(string) $one['postcode'] => (int) ($one['amount'] ?? 0)])->all(), 'isOn' => $product->is_on];
        }

        return $found;
    }

    public function set(User $by, int $spot, ?string $postcode, ?int $cents): void
    {
        DB::transaction(function () use ($by, $spot, $postcode, $cents): void {
            // Two people may change two postcodes at the same moment.
            $product = Product::query()->where('kind', Kind::Advert->value)->lockForUpdate()->get()->first(fn (Product $one): bool => $one->rules()->spot === $spot) ?? abort(409, 'Make the advert spots in Packages first.');
            $product->load('prices');
            $today = Product::today();
            // A price that starts later is a plan of its own, and gets the same change.
            $all = $product->prices->filter(fn (Price $one): bool => $one->starts_on->gt($today));
            $now = $product->price();
            $before = collect($now->rows ?? [])->first(fn (array $one): bool => ($one['postcode'] ?? null) === $postcode)['amount'] ?? null;

            foreach ([['starts_on' => $today, 'rows' => $now->rows ?? []], ...array_map(fn (Price $one): array => ['starts_on' => $one->starts_on, 'rows' => $one->rows], array_values($all->all()))] as $price) {
                $rows = array_values(array_filter($price['rows'], fn (array $one): bool => ($one['postcode'] ?? null) !== $postcode));
                $cents === null || $rows[] = $postcode === null ? ['amount' => $cents] : ['postcode' => $postcode, 'amount' => $cents];
                usort($rows, fn (array $a, array $b): int => strcmp((string) ($a['postcode'] ?? ''), (string) ($b['postcode'] ?? '')));

                if ($rows === []) {
                    throw ValidationException::withMessages(['price' => 'Set a price for all postcodes first.']);
                }

                $product->prices()->where('starts_on', $price['starts_on']->toDateString())->delete();
                $product->prices()->create(['starts_on' => $price['starts_on']->toDateString(), 'rows' => $rows, 'user_id' => $by->id]);
            }

            $this->audit->record('advert.priced', 'spot:'.$spot, ['postcode' => $postcode ?? 'all', 'price' => $before === null ? 'the usual' : Bill::money((int) $before)], ['postcode' => $postcode ?? 'all', 'price' => $cents === null ? 'the usual' : Bill::money($cents)]);
        });
    }
}
