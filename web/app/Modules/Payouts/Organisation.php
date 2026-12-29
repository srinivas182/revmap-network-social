<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Models\User;
use App\Modules\Payouts\Contracts\OrganisationPayouts;
use App\Modules\Places\Contracts\PostcodeInState;
use App\Platform\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class Organisation implements OrganisationPayouts
{
    private const STATES = ['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

    public function __construct(private Cashier $cashier, private Registry $registry, private Tax $tax, private Papers $papers, private Settings $settings) {}

    public function view(User $account): array
    {
        $profile = Profile::query()->where('user_id', $account->id)->first();
        $papers = TaxPaper::query()->where('user_id', $account->id)->orderByDesc('id')->limit(80)->get()->groupBy('withdrawal_id');
        $days = (int) $this->settings->get('payouts.bank-days');

        return [
            'details' => $profile === null ? null : ['status' => $profile->status, 'reason' => $profile->reason, 'name' => $profile->bank['name'], 'bankEnd' => $profile->bank_end, 'from' => $profile->bank_at->addDays($days)->isFuture() ? $this->cashier->from($profile)->toIso8601String() : null],
            'least' => (int) $this->settings->get('payouts.least') * 100, 'most' => (int) $this->settings->get('payouts.most') * 100, 'days' => $days,
            'payments' => array_values(Withdrawal::query()->where('user_id', $account->id)->orderByDesc('id')->limit(40)->get()->map(fn (Withdrawal $one): array => ['id' => $one->id, 'number' => $one->number(), 'label' => $one->label(), 'status' => $one->status, 'net' => $one->net, 'held' => $one->held, 'at' => ($one->paid_at ?? $one->created_at)->toIso8601String(), 'reason' => $one->status === 'failed' ? $one->reason : null, 'papers' => array_values(($papers[$one->id] ?? collect())->map(fn (TaxPaper $paper): array => ['id' => $paper->id, 'number' => $paper->number(), 'label' => TaxPaper::KINDS[$paper->kind]])->all())])->all()),
        ];
    }

    public function sum(User $account, int $cents): ?array
    {
        $profile = Profile::query()->where('user_id', $account->id)->first();

        if ($profile === null) {
            return null;
        }

        $sum = $this->tax->of($profile, $cents);

        return ['gross' => $cents, 'gst' => $sum['onTop'] ? $sum['gst'] : 0, 'held' => $sum['held'], 'net' => $sum['net'], 'why' => $sum['why']];
    }

    public function check(User $account, int $cents): string
    {
        $this->cashier->mayAsk($account, $cents);
        $profile = Profile::query()->where('user_id', $account->id)->firstOrFail();

        return Cashier::money($this->tax->of($profile, $cents)['net'])." to {$profile->bank['name']}, account ending in {$profile->bank_end}";
    }

    public function ask(User $account, int $cents): void
    {
        $this->cashier->ask($account, $cents);
    }

    public function read(Request $request, array $organisation): array
    {
        $input = $request->validate(['street' => ['required', 'string', 'max:200'], 'suburb' => ['required', 'string', 'max:100'], 'state' => ['required', Rule::in(self::STATES)], 'postcode' => ['required', 'digits:4', new PostcodeInState], 'holder' => ['required', 'string', 'max:100'], 'bsb' => ['required', 'regex:/^\d{3}[ -]?\d{3}$/'], 'number' => ['required', 'regex:/^[\d ]{5,12}$/'], 'signed' => ['required', 'string', 'min:3', 'max:120'], 'agree' => ['accepted']],
            ['street.required' => 'Type the street and number.', 'suburb.required' => 'Type the suburb.', 'state.required' => 'Choose the state.', 'postcode.required' => 'Type the postcode.', 'postcode.digits' => 'A postcode has 4 numbers.', 'holder.required' => 'Type the name on the account.', 'bsb.required' => 'Type the BSB.', 'bsb.regex' => 'A BSB has 6 numbers.', 'number.required' => 'Type the account number.', 'number.regex' => 'An account number has 5 to 10 numbers.', 'signed.required' => 'Type your name to sign.', 'agree.accepted' => 'Tick the box to agree.']);

        // A name that is not that of the organisation is refused, not only looked at. Nobody can put their own account here by mistake.
        if (! Registry::alike($organisation['name'], $input['holder'])) {
            throw ValidationException::withMessages(['holder' => "The account must be in the name of {$organisation['name']}."]);
        }

        if (Profile::query()->where('bank_mark', Profile::mark((string) preg_replace('/\D/', '', $input['bsb']), (string) preg_replace('/\D/', '', $input['number'])))->whereHas('user', fn (Builder $user) => $user->where('is_group', false))->exists()) {
            throw ValidationException::withMessages(['number' => 'This account belongs to a person here. Use the account of the organisation.']);
        }

        return [...$input, 'kind' => 'charity', 'tax' => 'abn', 'abn' => $organisation['abn'], 'name' => $organisation['name']];
    }

    public function words(string $abn): string
    {
        return $this->registry->look(['kind' => 'charity', 'tax' => 'abn', 'abn' => $abn])['words'];
    }

    public function save(User $account, array $input): void
    {
        $this->registry->save($account, $input);
    }

    public function paper(User $account, int $id): Response
    {
        return $this->papers->pdf(TaxPaper::query()->where('user_id', $account->id)->findOrFail($id));
    }
}
