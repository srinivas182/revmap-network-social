<?php

declare(strict_types=1);

namespace App\Platform\Settings;

/** A value Admin can change. The type decides how it is checked and stored. */
final readonly class SettingDefinition
{
    /**
     * @param  list<string>  $rules  extra Laravel validation rules
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $help,
        public string $type,
        public string|int|bool|null $default,
        public array $rules = [],
        /** A second person must agree, and it cannot be tried out. */
        public bool $isSensitive = false,
        /** @var array{int, int}|null the lowest and highest value that is normal; outside it, Admin gets a warning first */
        public ?array $normal = null,
    ) {}

    /** @return list<string> */
    public function validationRules(): array
    {
        return [...match ($this->type) {
            'integer' => ['required', 'integer'],
            'boolean' => ['required', 'boolean'],
            'email' => ['nullable', 'email:rfc,filter'],
            default => ['nullable', 'string', 'max:255'],
        }, ...$this->rules];
    }

    public function cast(mixed $value): string|int|bool|null
    {
        return match (true) {
            $value === null || $value === '' => null,
            $this->type === 'integer' => (int) $value,
            $this->type === 'boolean' => (bool) $value,
            default => (string) $value,
        };
    }
}
