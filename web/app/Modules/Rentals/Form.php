<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use App\Platform\Support\PhoneNumber;

/**
 * The questions. They follow the standard form of Victoria, the strictest state, and are the same everywhere:
 * who you are, where you work, what you earn, where you lived and who knows you. There is no box for anything else.
 */
final class Form
{
    /** Most papers of one kind. Victoria allows two, so nobody is asked for more. */
    public const PAPERS = 2;

    public const PAPER_KINDS = [
        'identity' => ['Driver licence', 'Passport', 'Proof of age card', 'Medicare card', 'Other photo ID'], 'income' => ['Payslip', 'Bank statement without the payments', 'Centrelink statement', 'Letter from my employer', 'Tax return', 'Proof of savings'],
    ];

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        $phone = ['string', 'max:20', new PhoneNumber];

        return [
            'name' => ['required', 'string', 'max:120'], 'born' => ['required', 'date_format:Y-m-d', 'before:'.today()->subYears(15)->toDateString(), 'after:1900-01-01'], 'phone' => ['required', ...$phone], 'address' => ['required', 'string', 'max:200'],
            'work' => ['nullable', 'array:employer,address,income'], 'work.employer' => ['nullable', 'string', 'max:120'], 'work.address' => ['nullable', 'string', 'max:200'], 'work.income' => ['nullable', 'integer', 'between:0,100000'],
            'other' => ['nullable', 'string', 'max:300'],
            'homes' => ['array', 'max:4'], 'homes.*' => ['array:address,from,to,name,email,phone'], 'homes.*.address' => ['required', 'string', 'max:200'], 'homes.*.from' => ['required', 'date_format:Y-m'], 'homes.*.to' => ['nullable', 'date_format:Y-m'], 'homes.*.name' => ['nullable', 'string', 'max:120'], 'homes.*.email' => ['nullable', 'email:rfc,filter', 'max:190'], 'homes.*.phone' => ['nullable', ...$phone],
            'people' => ['array', 'max:2'], 'people.*' => ['array:name,email,phone'], 'people.*.name' => ['required', 'string', 'max:120'], 'people.*.email' => ['nullable', 'email:rfc,filter', 'max:190'], 'people.*.phone' => ['nullable', ...$phone],
        ];
    }

    /** @return array<string, string> */
    public static function says(): array
    {
        return ['born.before' => 'Check your date of birth.', 'homes.*.address.required' => 'Type the address, or take this home away.', 'homes.*.from.required' => 'Choose the month you moved in.', 'people.*.name.required' => 'Type the name, or take this person away.'];
    }

    /**
     * What still helps, in the words of the person. Nothing here stops them.
     *
     * @param  array<string, mixed>  $form
     * @param  array<string, int>  $papers  how many of each kind
     * @return list<string>
     */
    public static function missing(array $form, array $papers): array
    {
        return array_keys(array_filter([
            'Add one paper that shows who you are' => ($papers['identity'] ?? 0) === 0, 'Add one paper that shows you can pay the rent' => ($papers['income'] ?? 0) === 0,
            'Tell where you work, or how you pay the rent' => blank($form['work']['employer'] ?? null) && blank($form['other'] ?? null), 'Add someone who knows you, or the last place you rented' => ($form['homes'] ?? []) === [] && ($form['people'] ?? []) === [],
        ]));
    }
}
