<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Models\User;
use App\Modules\People\Contracts\BusinessRegister;
use App\Platform\Audit\Audit;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Takes the tax and bank details of a member, looks at them, and says what a person at SRE must check. */
final readonly class Registry
{
    public function __construct(private BusinessRegister $register, private Settings $settings, private News $news, private Audit $audit) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{abn: string|null, found: array{found: bool, active: bool, name: string|null, type: string|null, state: string|null, gst: bool}|null, statement: string|null, words: string}
     */
    public function look(array $input): array
    {
        $isPerson = $input['kind'] === 'person';
        $wants = ! $isPerson || $input['tax'] === 'abn';
        $abn = $wants ? $this->register->tidy((string) ($input['abn'] ?? '')) : null;

        if ($wants && $abn === null) {
            throw ValidationException::withMessages(['abn' => strlen((string) preg_replace('/\D/', '', (string) ($input['abn'] ?? ''))) === 11 ? 'These 11 numbers are not a real ABN. The first two are a check on the other nine, so made-up numbers do not fit.' : 'An ABN has 11 numbers.']);
        }

        $found = $abn === null ? null : $this->register->look($abn);

        if ($found !== null && ! $found['active']) {
            throw ValidationException::withMessages(['abn' => $found['found'] ? 'The register says that this ABN is not active.' : 'The register does not know this ABN.']);
        }

        $statement = $isPerson && $input['tax'] === 'hobby' ? 'hobby' : null;

        return ['abn' => $abn, 'found' => $found, 'statement' => $statement, 'words' => Words::for((string) ($this->settings->real('billing.seller-name') ?: 'Social Real Estate'), (string) $input['kind'], $abn !== null, $found['gst'] ?? false, $statement)];
    }

    /**
     * Only numbers that a bank in Australia can take.
     *
     * @param  array<string, mixed>  $input
     * @return array{name: string, bsb: string, number: string}
     */
    public static function bank(array $input): array
    {
        $bank = ['name' => trim((string) $input['holder']), 'bsb' => (string) preg_replace('/\D/', '', (string) $input['bsb']), 'number' => (string) preg_replace('/\D/', '', (string) $input['number'])];
        // Banks take 5 to 9 numbers in their file, and a BSB of one repeated number does not exist.
        $wrong = array_filter([
            'holder' => preg_match('/\pL{2}/u', $bank['name']) === 1 ? null : 'Type the name on the account, with letters.',
            'bsb' => strlen($bank['bsb']) === 6 && $bank['bsb'] !== str_repeat($bank['bsb'][0], 6) ? null : 'This is not a BSB. It has 6 numbers, such as 063-000.',
            'number' => strlen($bank['number']) >= 5 && strlen($bank['number']) <= 9 && trim($bank['number'], '0') !== '' ? null : 'This is not an account number. It has 5 to 9 numbers.',
        ]);

        return $wrong === [] ? $bank : throw ValidationException::withMessages($wrong);
    }

    /** @param array<string, mixed> $input */
    public function save(User $user, array $input): Profile
    {
        $seen = $this->look($input);
        $old = Profile::query()->where('user_id', $user->id)->first();
        $bank = blank($input['number'] ?? null) && $old !== null ? $old->bank : self::bank($input);

        $mark = Profile::mark($bank['bsb'], $bank['number']);
        $isNew = $old === null || $old->bank_mark !== $mark;
        $name = trim((string) $input['name']);
        $doubts = $this->doubts($user, (string) $input['kind'], $name, $seen, $bank['name'], $mark, trim((string) $input['signed']));

        $profile = DB::transaction(function () use ($user, $input, $seen, $bank, $mark, $isNew, $old, $name, $doubts): Profile {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (Withdrawal::query()->where('user_id', $user->id)->whereIn('status', ['asked', 'prepared'])->exists()) {
                throw ValidationException::withMessages(['kind' => 'You have a payment on its way. Change your details after it, or cancel it first.']);
            }

            return Profile::query()->updateOrCreate(['user_id' => $user->id], [
                'kind' => $input['kind'], 'name' => $name, 'address' => ['street' => trim((string) $input['street']), 'suburb' => trim((string) $input['suburb']), 'state' => $input['state'], 'postcode' => $input['postcode']],
                'abn' => $seen['abn'], 'abn_name' => $seen['found']['name'] ?? null, 'gst' => $seen['found']['gst'] ?? false, 'statement' => $seen['statement'], 'signed_words' => $seen['words'], 'signed_by' => trim((string) $input['signed']), 'signed_drawing' => $input['drawn'] ?? null, 'signed_at' => now(),
                'bank' => $bank, 'bank_end' => mb_substr($bank['number'], -3), 'bank_mark' => $mark, 'bank_at' => $isNew ? now() : $old->bank_at, 'status' => $doubts === [] ? 'ok' : 'waiting', 'doubts' => $doubts, 'reason' => null, 'decided_by' => null, 'decided_at' => null,
            ]);
        });
        $this->audit->record('payout.details', "user:{$user->id}", after: ['kind' => $profile->kind, 'abn' => $profile->abn !== null, 'gst' => $profile->gst, 'new bank account' => $isNew]);
        $this->news->profile($profile, $isNew);

        return $profile;
    }

    public function decide(Profile $profile, bool $isOk, ?bool $gst, ?string $reason, User $by): void
    {
        abort_if($profile->user_id === $by->id, 403, 'These are your own details. Another person must look.');
        $words = $gst === true && ! $profile->gst ? Words::for((string) $this->settings->real('billing.seller-name'), $profile->kind, true, true, null) : $profile->signed_words;
        // They did not sign the part about GST, because we could not know it then. So they sign again.
        $signAgain = $isOk && $words !== $profile->signed_words;
        $profile->update(['status' => $isOk && ! $signAgain ? 'ok' : 'refused', 'reason' => $signAgain ? 'You are registered for GST. Please go through your details again and sign once more.' : $reason, 'decided_by' => $by->id, 'decided_at' => now()]);
        $this->audit->record($profile->status === 'ok' ? 'payout.details-ok' : 'payout.details-refused', "user:{$profile->user_id}", reason: $profile->reason);
        $this->news->decided($profile);
    }

    /**
     * @param  array{abn: string|null, found: array{found: bool, active: bool, name: string|null, type: string|null, state: string|null, gst: bool}|null, statement: string|null, words: string}  $seen
     * @return list<string>
     */
    private function doubts(User $user, string $kind, string $name, array $seen, string $holder, string $mark, string $signed): array
    {
        $found = $seen['found'];
        $isOnePerson = $found !== null && preg_match('/individual|sole trader/i', (string) $found['type']) === 1;

        return array_values(array_filter([
            $seen['abn'] !== null && $found === null ? 'The ABN register did not answer. Look up the ABN by hand.' : null,
            $found !== null && ! self::alike($name, (string) $found['name']) ? "The register has another name: {$found['name']}." : null,
            $found !== null && filled($found['type']) && $isOnePerson !== ($kind === 'person') ? "The register says: {$found['type']}. The member said: ".Profile::KINDS[$kind].'.' : null,
            ! self::alike($name, $holder) ? 'The bank account has another name.' : null,
            $kind === 'person' && ! self::alike($name, $signed) ? "They signed with another name: {$signed}." : null,
            Profile::query()->where('bank_mark', $mark)->where('user_id', '<>', $user->id)->exists() ? 'Another member uses the same bank account.' : null,
            $kind === 'charity' ? 'Check that this person may receive money for the group.' : null,
        ]));
    }

    /** Registers write "PRICE, DANIEL JOHN" and banks write "D PRICE". One long word in common, and no clash, is enough to not bother a person. */
    public static function alike(string $one, string $other): bool
    {
        $words = fn (string $name): array => array_values(array_diff(array_filter(explode(' ', trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($name)))))), ['the', 'pty', 'ltd', 'limited', 'mr', 'mrs', 'ms', 'and', 'trustee', 'for', 'trust', 'inc', 'incorporated']));
        [$a, $b] = [$words($one), $words($other)];
        [$short, $long] = count($a) <= count($b) ? [$a, $b] : [$b, $a];
        $same = array_filter($short, fn (string $word): bool => in_array($word, $long, true));
        $rest = array_filter($short, fn (string $word): bool => ! in_array($word, $long, true) && ! (strlen($word) === 1 && array_filter($long, fn (string $full): bool => $full[0] === $word) !== []));
        // Initials on one side stand for a whole word on the other.
        $rest = array_filter($rest, fn (string $word): bool => ! in_array($word[0], array_filter($long, fn (string $full): bool => strlen($full) === 1), true));

        return array_filter($same, fn (string $word): bool => strlen($word) > 1) !== [] && $rest === [];
    }
}
