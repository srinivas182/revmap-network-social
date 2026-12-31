<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Models\User;
use App\Modules\Places\Contracts\PostcodeInState;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Settings\Settings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The steps in which a member says who they are for the tax office, and which bank account is theirs. */
final class DetailsController
{
    private const STATES = ['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

    public function __construct(private readonly Registry $registry, private readonly Settings $settings) {}

    public function show(#[CurrentUser] User $user): Response
    {
        $now = Profile::query()->where('user_id', $user->id)->first();

        return Inertia::render('payouts/details', [
            'kinds' => array_map(fn (string $key, string $label): array => ['key' => $key, 'label' => $label], array_keys(Profile::KINDS), Profile::KINDS), 'states' => self::STATES, 'percent' => (int) $this->settings->get('payouts.hold-back'), 'over' => (int) $this->settings->get('payouts.hold-over'), 'days' => (int) $this->settings->get('payouts.bank-days'),
            'now' => $now === null ? null : ['kind' => $now->kind, 'tax' => $now->abn !== null ? 'abn' : ($now->statement ?? 'none'), 'abn' => $now->abn ?? '', 'name' => $now->name, ...$now->address, 'bankEnd' => $now->bank_end, 'status' => $now->status, 'reason' => $now->reason],
            'me' => $user->name,
            // While money goes to the old account, the details stay. The page says so before anything is typed.
            'moving' => (int) Withdrawal::query()->where('user_id', $user->id)->whereIn('status', ['asked', 'prepared'])->sum('net'),
        ]);
    }

    /** Looks at the first steps, and gives the words to sign. */
    public function check(Request $request): JsonResponse
    {
        $seen = $this->registry->look($request->validate($this->who(), $this->words()));

        return response()->json(['words' => $seen['words'], 'name' => $seen['found']['name'] ?? null, 'gst' => $seen['found']['gst'] ?? null]);
    }

    /** Says at once when a number cannot be right. Nothing is kept here. */
    public function bank(Request $request): JsonResponse
    {
        Registry::bank($request->validate(['holder' => ['required', 'string', 'max:100'], 'bsb' => ['required', 'string', 'max:12'], 'number' => ['required', 'string', 'max:20']], $this->words()));

        return response()->json(['ok' => true]);
    }

    public function save(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $hasBank = Profile::query()->where('user_id', $user->id)->exists();
        $profile = $this->registry->save($user, $request->validate([
            ...$this->who(), 'name' => ['required', 'string', 'min:3', 'max:200'], 'street' => ['required', 'string', 'max:200'], 'suburb' => ['required', 'string', 'max:100'], 'state' => ['required', Rule::in(self::STATES)], 'postcode' => ['required', 'digits:4', new PostcodeInState],
            // Someone who changes only their address does not type the account again.
            'holder' => [$hasBank ? 'required_with:number' : 'required', 'nullable', 'string', 'max:100'], 'bsb' => [$hasBank ? 'required_with:number' : 'required', 'nullable', 'regex:/^\d{3}[ -]?\d{3}$/'], 'number' => [$hasBank ? 'nullable' : 'required', 'regex:/^[\d ]{5,12}$/'],
            'signed' => ['required', 'string', 'min:3', 'max:120'], 'agree' => ['accepted'], 'drawn' => ['nullable', 'string', 'max:12000', 'regex:/^M\d{1,3} \d{1,3}( [ML]\d{1,3} \d{1,3})*$/'],
        ], $this->words()));
        // The next change asks again who it is, also a minute later.
        $request->session()->forget([EnsureRecentSignIn::SESSION, EnsureRecentSignIn::SHOWN]);

        return redirect('/payout')->with('message', $profile->status === 'ok' ? 'Saved. You can move your money now.' : 'Saved. A person at SRE looks at it, and you hear from us soon.');
    }

    /** @return array<string, list<mixed>> */
    private function who(): array
    {
        return ['kind' => ['required', Rule::in(array_keys(Profile::KINDS))], 'tax' => ['required_if:kind,person', 'nullable', Rule::in(['abn', 'hobby', 'none'])], 'abn' => ['nullable', 'string', 'max:20']];
    }

    /** @return array<string, string> */
    private function words(): array
    {
        return ['kind.required' => 'Choose who earns the money.', 'tax.required_if' => 'Choose one.', 'name.required' => 'Type the name.', 'street.required' => 'Type the street and number.', 'suburb.required' => 'Type the suburb.', 'state.required' => 'Choose the state.', 'postcode.required' => 'Type the postcode.', 'postcode.digits' => 'A postcode has 4 numbers.', 'holder.required' => 'Type the name on the account.', 'holder.required_with' => 'Type the name on the account.', 'bsb.required' => 'Type the BSB.', 'bsb.required_with' => 'Type the BSB.', 'bsb.regex' => 'A BSB has 6 numbers.', 'number.required' => 'Type the account number.', 'number.regex' => 'An account number has 5 to 9 numbers.', 'signed.required' => 'Type your name to sign.', 'agree.accepted' => 'Tick the box to agree.'];
    }
}
