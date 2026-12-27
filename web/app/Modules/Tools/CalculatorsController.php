<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Modules\Billing\Contracts\PackageLife;
use App\Modules\Billing\Contracts\SellingFees;
use App\Platform\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What buying and selling costs. Anyone may use it, without an account. */
final class CalculatorsController
{
    public function show(Request $request, Settings $settings, SellingFees $fees): Response
    {
        $price = min(50_000_000, max(50_000, (int) preg_replace('/\D/', '', (string) $request->string('price')->limit(12, '')) ?: 750_000));
        $state = array_key_exists($asked = (string) $request->string('state'), Duty::NAMES) ? $asked : 'VIC';

        return Inertia::render('tools/calculators', [
            'tab' => in_array($tab = (string) $request->query('show'), ['buy', 'loan', 'sell'], true) ? $tab : 'buy', 'price' => $price, 'state' => $state, 'states' => Duty::NAMES, 'rate' => (float) $settings->get('tools.rate'),
            'fees' => $fees->forSale($price), 'months' => app(PackageLife::class)->ownerMonths(),
        ])->withViewData(['seo' => ['title' => 'Calculators: stamp duty, loan and selling', 'description' => 'Work out stamp duty in every state, what a loan costs each month, and what selling costs on Social Real Estate.', 'url' => url('/calculators'), 'picture' => url('/share-picture.jpg'), 'list' => true, 'data' => []]]);
    }

    public function duty(Request $request, Duty $duty): JsonResponse
    {
        $input = $request->validate(['state' => ['required', Rule::in(array_keys(Duty::NAMES))], 'price' => ['required', 'integer', 'between:1,100000000'], 'who' => ['required', Rule::in(['live', 'first', 'let'])], 'new' => ['nullable', 'boolean']]);

        $of = fn (string $state): array => $duty->of($state, (int) $input['price'], $input['who'], (bool) ($input['new'] ?? false));

        // The same home in every state, so someone sees where they stand.
        return response()->json([...$of($input['state']), 'states' => array_map(fn (string $state): array => ['state' => $state, 'sum' => ($one = $of($state))['sum'], 'isMost' => $one['isMost']], array_keys(Duty::NAMES))]);
    }

    /** Many homes at once, each as STATE:price, for a list that someone compares. */
    public function homes(Request $request, Duty $duty): JsonResponse
    {
        $input = $request->validate(['who' => ['required', Rule::in(['live', 'first', 'let'])], 'homes' => ['required', 'string', 'max:800', 'regex:/^(VIC|NSW|QLD|WA|SA|TAS|ACT|NT):[1-9]\d{0,8}(,(VIC|NSW|QLD|WA|SA|TAS|ACT|NT):[1-9]\d{0,8}){0,39}$/']]);
        $found = [];

        foreach (array_unique(explode(',', $input['homes'])) as $home) {
            [$state, $price] = explode(':', $home);
            $one = $duty->of($state, (int) $price, $input['who']);
            $found[$home] = ['sum' => $one['sum'], 'isMost' => $one['isMost']];
        }

        return response()->json($found);
    }

    public function fees(Request $request, SellingFees $fees): JsonResponse
    {
        return response()->json($fees->forSale((int) $request->validate(['price' => ['required', 'integer', 'between:1,100000000']])['price']));
    }
}
