<?php

declare(strict_types=1);

namespace App\Platform\Support;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/** Only the name of the street. The number, the suburb, the state and the postcode have boxes of their own, or the address reads twice (Wes, 2 January 2027). */
final class StreetName implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    /** @param array<string, mixed> $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $street = trim((string) (is_scalar($value) ? $value : ''));
        $suburb = trim((string) ($this->data['suburb'] ?? ''));

        // "1st Avenue" is a name, and "12 Bay Road" is not. "Geelong Road" is fine in Geelong, and "Bay Road, Geelong" is not.
        $isWhole = preg_match('/^\d+[a-z]?(\s*[\/-]\s*\d+[a-z]?)?\s+\pL/iu', $street) === 1 || str_contains($street, ',') || preg_match('/\b\d{4}$/', $street) === 1
            || preg_match('/\s(VIC|NSW|QLD|TAS|ACT)$/i', $street) === 1 || ($suburb !== '' && Str::endsWith(Str::lower($street), ' '.Str::lower($suburb)));
        $isWhole && $fail('Only the name of the street, such as Smith Street. The number, the suburb and the postcode have their own boxes.');
    }
}
