<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Platform\Support\PhoneNumber;
use Illuminate\Validation\Rule;

/** The full form of a buyer: who buys, the loan, deposit and settlement, and special wishes. */
final class Answers
{
    public const WHO = ['me' => 'I am the buyer', 'person' => 'On behalf of another buyer', 'company' => 'On behalf of a company'];

    public const PAPERS = ['licence' => 'Driver licence', 'passport' => 'Passport', 'card' => 'Photo card'];

    public const STATES = ['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

    /**
     * The conveyancer of the buyer.
     *
     * @return array<string, list<mixed>>
     */
    public static function legal(bool $isDraft): array
    {
        return [
            'legal' => ['nullable', 'array:firm,name,email,phone,reference,street,suburb,postcode,state'], 'legal.firm' => ['nullable', 'string', 'max:120'], 'legal.name' => ['nullable', 'string', 'max:80'], 'legal.email' => ['nullable', 'string', 'max:190', ...($isDraft ? [] : ['email:rfc,filter'])], 'legal.phone' => ['nullable', 'string', 'max:20', ...($isDraft ? [] : [new PhoneNumber])],
            'legal.reference' => ['nullable', 'string', 'max:80'], 'legal.street' => ['nullable', 'string', 'max:200'], 'legal.suburb' => ['nullable', 'string', 'max:80'], 'legal.postcode' => ['nullable', 'string', 'max:4'], 'legal.state' => ['nullable', Rule::in(self::STATES)],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function rules(Round $round, bool $isDraft): array
    {
        $must = $isDraft || $round->options === null || $round->type === 'interest' ? 'nullable' : 'required';
        // Nobody is asked about a loan when the seller does not take offers that wait for one.
        $asksLoan = ! $isDraft && $round->options !== null && $round->type !== 'interest' && in_array('finance', $round->terms['conditions'], true);

        return [
            'more' => [$must, 'array:buyers,loan,deposit,settle,texts'],
            'more.buyers' => [$must, 'array', 'max:4'],
            'more.buyers.*' => ['array:for,first,middle,last,email,phone,address,suburb,state,postcode,company,abn,docType,docNumber'],
            'more.buyers.*.for' => [$must, Rule::in(array_keys(self::WHO))], 'more.buyers.*.first' => [$must, 'string', 'max:60'], 'more.buyers.*.last' => [$must, 'string', 'max:60'], 'more.buyers.*.email' => [$must, ...($isDraft ? ['string'] : ['email:rfc,filter']), 'max:190'], 'more.buyers.*.phone' => [$must, 'string', 'max:20', ...($isDraft ? [] : [new PhoneNumber])],
            'more.buyers.*.middle' => ['nullable', 'string', 'max:60'], 'more.buyers.*.address' => ['nullable', 'string', 'max:200'], 'more.buyers.*.suburb' => ['nullable', 'string', 'max:80'], 'more.buyers.*.state' => ['nullable', Rule::in(self::STATES)], 'more.buyers.*.postcode' => ['nullable', ...($isDraft ? ['string', 'max:4'] : ['digits:4'])],
            'more.buyers.*.docType' => ['nullable', Rule::in(array_keys(self::PAPERS))], 'more.buyers.*.docNumber' => ['nullable', 'string', 'max:40'], 'more.buyers.*.company' => ['nullable', ...($isDraft ? [] : ['required_if:more.buyers.*.for,company']), 'string', 'max:120'], 'more.buyers.*.abn' => ['nullable', 'string', 'max:14'],
            'more.loan' => ['nullable', 'array:needs,spoke,sum,lender,days,date,broker,brokerEmail,brokerPhone'],
            'more.loan.needs' => [$asksLoan ? 'required' : 'nullable', 'boolean'], 'more.loan.spoke' => ['nullable', 'boolean'],
            'more.loan.sum' => ['nullable', ...($isDraft ? [] : ['required_if:more.loan.needs,true,1']), 'integer', 'min:1000', 'max:1000000000'], 'more.loan.lender' => ['nullable', 'string', 'max:120'], 'more.loan.date' => ['nullable', 'date_format:Y-m-d', ...($isDraft ? [] : ['after:today'])], 'more.loan.days' => ['nullable', ...($isDraft || filled(request()->input('more.loan.date')) ? [] : ['required_if:more.loan.needs,true,1']), 'integer', 'min:1', 'max:120'],
            'more.loan.broker' => ['nullable', 'string', 'max:120'], 'more.loan.brokerEmail' => ['nullable', 'string', 'max:190', ...($isDraft ? [] : ['email:rfc,filter'])], 'more.loan.brokerPhone' => ['nullable', 'string', 'max:20', ...($isDraft ? [] : [new PhoneNumber])],
            'more.deposit' => ['nullable', 'array:sum,exchange,days'], 'more.deposit.sum' => ['nullable', 'integer', 'min:0', 'max:1000000000'], 'more.deposit.exchange' => ['nullable', 'integer', 'min:0', 'max:1000000000'], 'more.deposit.days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'more.settle' => ['nullable', 'array:day,possession,flexible'], 'more.settle.day' => ['nullable', 'date_format:Y-m-d', ...($isDraft ? [] : ['after:today'])], 'more.settle.possession' => ['nullable', 'date_format:Y-m-d', ...($isDraft ? [] : ['after:today'])], 'more.settle.flexible' => ['nullable', 'boolean'],
            'more.texts' => ['nullable', 'array:goods,special,comments'], 'more.texts.goods' => ['nullable', 'string', 'max:2000'], 'more.texts.special' => ['nullable', 'string', 'max:2000'], 'more.texts.comments' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public const WORDS = [
        'more.buyers.*.for.required' => 'Say who buys.', 'more.buyers.*.first.required' => 'Write the first name.', 'more.buyers.*.last.required' => 'Write the last name.', 'more.buyers.*.email.required' => 'Write an email.', 'more.buyers.*.email.email' => 'Type a full email address.', 'more.buyers.*.phone.required' => 'Write a phone number.', 'more.buyers.*.company.required_if' => 'Write the name of the company.',
        'more.loan.needs.required' => 'Say if you need a loan.', 'more.loan.sum.required_if' => 'How much do you borrow?', 'more.loan.days.required_if' => 'In how many days does the bank say yes?', 'more.loan.brokerEmail.email' => 'Type a full email address.', 'more.loan.date.after' => 'Choose a day that is still to come.', 'more.buyers.*.postcode.digits' => 'A postcode has 4 numbers.', 'more.settle.day.after' => 'Choose a day that is still to come.', 'more.settle.possession.after' => 'Choose a day that is still to come.',
    ];
}
