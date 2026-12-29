<?php

declare(strict_types=1);

namespace App\Modules\Places\Contracts;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/** A postcode belongs to its state. "Melbourne ACT 3000" is a slip of the finger, and nobody would find that home. */
final class PostcodeInState implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    /** @param  array<string, mixed>  $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $state = $this->data['state'] ?? null;

        if (! is_string($value) && ! is_int($value) || ! is_string($state) || $state === '') {
            return;
        }

        $states = app(PlaceFinder::class)->statesOf((string) $value);

        // A few postcodes cross a border, and a new one can be missing in our list. Then we trust the person.
        if ($states !== [] && ! in_array($state, $states, true)) {
            $fail("{$value} is a postcode in ".implode(' or ', $states).", not in {$state}.");
        }
    }
}
