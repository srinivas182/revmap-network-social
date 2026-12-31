<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** SRE sets the six levels and the lowest fee, tries them out, and sees each bonus. */
final readonly class BonusController
{
    public function __construct(private Bonuses $bonuses, private Settings $settings, private Audit $audit, private Features $features) {}

    public function index(): Response
    {
        return $this->page('seller');
    }

    /** The same page for a commercial property that was let. A home for rent has no bonus, as on the old site. */
    public function tenant(): Response
    {
        return $this->page('tenant-commercial');
    }

    private function page(string $kind): Response
    {
        $isSale = $kind === 'seller';
        // What was paid for a tenant before stays in the list.
        $kinds = $isSale ? ['seller'] : ['tenant', 'tenant-commercial'];
        $all = SellerBonus::query()->whereIn('kind', $kinds)->with('referral.agent:id,name')->latest('id')->limit(100)->get();
        $parts = DB::table('seller_bonus_parts')->leftJoin('users', 'users.id', '=', 'user_id')->whereIn('seller_bonus_id', $all->modelKeys())->orderBy('level')->get(['seller_bonus_id', 'level', 'share', 'cents', 'users.name'])->groupBy('seller_bonus_id');
        $sum = SellerBonus::query()->whereIn('kind', $kinds)->toBase()->selectRaw("count(*) filter (where status in ('waiting', 'billed')) as open, coalesce(sum(amount) filter (where status in ('waiting', 'billed')), 0) as owed, coalesce(sum(divided) filter (where status = 'paid'), 0) as paid")->first();

        return Inertia::render('referrals/bonus', [
            'kind' => $kind, 'on' => $isSale ? $this->bonuses->isOn() : $this->bonuses->forTenants(), 'pays' => $this->features->enabled('referrals.pay'), 'levels' => array_values($this->bonuses->levels($kind)), 'least' => $isSale ? $this->bonuses->least() : null, 'waitDays' => (int) $this->settings->get('referrals.wait-days'), 'gst' => (bool) $this->settings->get('billing.gst'), 'states' => SellerBonus::STATES,
            'sums' => ['open' => (int) $sum?->open, 'owed' => (int) $sum?->owed, 'paid' => (int) $sum?->paid, 'given' => (int) DB::table('seller_bonus_parts')->whereIn('seller_bonus_id', SellerBonus::query()->select('id')->whereIn('kind', $kinds))->sum('cents')],
            'bonuses' => $all->map(fn (SellerBonus $one): array => [
                'id' => $one->id, 'place' => $one->referral->kind !== Kind::Tenant ? $one->referral->place() : trim("{$one->referral->name}, ".($one->referral->home_words ?? $one->referral->place()), ', '), 'agent' => $one->referral->agent?->name, 'price' => $one->price, 'rate' => Bonuses::percent($one->rate), 'amount' => $one->amount, 'divided' => $one->divided, 'status' => $one->status, 'readyAt' => $one->ready_at?->toIso8601String(), 'at' => $one->created_at->toIso8601String(),
                'parts' => array_map(fn (stdClass $part): array => ['level' => (int) $part->level, 'name' => $part->name, 'share' => Bonuses::percent((int) $part->share), 'cents' => (int) $part->cents], $parts->get($one->id)?->all() ?? []),
            ]),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        return $this->keep($request, 'seller', ['required', 'integer', 'min:1', 'max:500'], ['least.max' => 'At most 5% of the sold price.', 'least.min' => 'More than nothing.']);
    }

    public function saveTenant(Request $request): RedirectResponse
    {
        // One week of rent is fixed, so there are only the levels to set.
        return $this->keep($request, 'tenant-commercial', ['nullable'], []);
    }

    /**
     * @param  list<string>  $rules
     * @param  array<string, string>  $words
     */
    private function keep(Request $request, string $kind, array $rules, array $words): RedirectResponse
    {
        $input = $request->validate(['levels' => ['required', 'array', 'size:'.Bonuses::LEVELS], 'levels.*' => ['required', 'integer', 'min:0', 'max:'.Bonuses::WHOLE], 'least' => $rules], ['levels.*.required' => 'Write a percentage, or 0.', ...$words]);
        $sum = array_sum(array_map(intval(...), $input['levels']));

        if ($sum > Bonuses::WHOLE) {
            return back()->withErrors(['levels' => 'Together they are '.Bonuses::percent($sum).'. More than 100% cannot be divided.']);
        }

        $before = $this->bonuses->levels($kind);
        DB::transaction(function () use ($input, $kind): void {
            foreach (array_values($input['levels']) as $at => $share) {
                DB::table('referral_levels')->where(['kind' => $kind, 'level' => $at + 1])->update(['share' => (int) $share]);
            }
        });
        $kind !== 'seller' || (int) $this->settings->get('referrals.least') === (int) $input['least'] || $this->settings->set('referrals.least', (int) $input['least'], 'Changed on the page of the levels');
        $this->audit->record('referrals.levels', "{$kind}-bonus", before: ['levels' => $before], after: ['levels' => $this->bonuses->levels($kind)]);

        return back()->with('message', 'Saved. It counts for what is paid from now on.');
    }
}
