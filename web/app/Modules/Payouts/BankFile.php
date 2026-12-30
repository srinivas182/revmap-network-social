<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Modules\Integrations\Contracts\Credentials;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The file that Australian banks take for many payments at once. They call it ABA, Direct Entry or Cemtex.
 * Every line has 120 signs, and every value has a fixed place.
 */
final readonly class BankFile
{
    public function __construct(private Credentials $credentials) {}

    public function make(Batch $batch): string
    {
        $from = $this->credentials->for('bank-file') ?? throw new Refused('The bank account of SRE is not in Integrations.');
        $all = $batch->withdrawals()->where('status', 'sent')->orderBy('id')->get();
        $sum = (int) $all->sum('net');
        $name = $from['account_name'];
        $trace = self::bsb($from['bsb']).self::right($from['number'], 9).self::left($name, 16);
        $lines = ['0'.str_repeat(' ', 17).'01'.self::left($from['bank'], 3).str_repeat(' ', 7).self::left($name, 26).self::digits($from['user_id'], 6).self::left('SRE '.$batch->number(), 12).CarbonImmutable::now('Australia/Melbourne')->format('dmy').str_repeat(' ', 40)];

        foreach ($all as $one) {
            $lines[] = '1'.self::bsb($one->to['bsb']).self::right($one->to['number'], 9).' 50'.self::digits((string) $one->net, 10).self::left($one->to['name'], 32).self::left("SRE {$one->number()}", 18).$trace.str_repeat('0', 8);
        }

        $isBalanced = $from['balance'] === 'Yes';

        if ($isBalanced) {
            $lines[] = '1'.self::bsb($from['bsb']).self::right($from['number'], 9).' 13'.self::digits((string) $sum, 10).self::left($name, 32).self::left('SRE '.$batch->number(), 18).$trace.str_repeat('0', 8);
        }

        $lines[] = '7999-999'.str_repeat(' ', 12).self::digits((string) ($isBalanced ? 0 : $sum), 10).self::digits((string) $sum, 10).self::digits((string) ($isBalanced ? $sum : 0), 10).str_repeat(' ', 24).self::digits((string) ($all->count() + ($isBalanced ? 1 : 0)), 6).str_repeat(' ', 40);

        return implode("\r\n", $lines)."\r\n";
    }

    private static function bsb(string $bsb): string
    {
        $digits = (string) preg_replace('/\D/', '', $bsb);

        return substr($digits, 0, 3).'-'.substr($digits, 3, 3);
    }

    /** Banks take plain letters, numbers and a few signs only. */
    private static function plain(string $words): string
    {
        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace("/[^A-Za-z0-9 &'(),.\\/-]/", ' ', Str::ascii($words))));
    }

    private static function left(string $words, int $length): string
    {
        return str_pad(substr(self::plain($words), 0, $length), $length);
    }

    private static function right(string $number, int $length): string
    {
        return str_pad(self::fit((string) preg_replace('/\D/', '', $number), $length), $length, ' ', STR_PAD_LEFT);
    }

    private static function digits(string $number, int $length): string
    {
        return str_pad(self::fit((string) preg_replace('/\D/', '', $number), $length), $length, '0', STR_PAD_LEFT);
    }

    /** A number that does not fit is never cut, because that would be another account or another amount. */
    private static function fit(string $digits, int $length): string
    {
        return strlen($digits) <= $length ? $digits : throw new Refused("A number is too long for the bank file: it may have {$length} numbers.");
    }
}
