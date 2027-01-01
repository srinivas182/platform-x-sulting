<?php

namespace App\Modules\Settings;

final readonly class Definition
{
    public function __construct(
        public string $key,
        public string $group,
        public string $label,
        public string $help,
        public string $type,
        public string|int|float $default,
        public bool $needsApproval = false,
        public bool $money = false,
        public int|float $max = 100,
    ) {}

    /** @return list<string> */
    public function rules(): array
    {
        return match ($this->type) {
            'percent' => ['required', 'numeric', 'min:0', "max:{$this->max}", 'decimal:0,2'],
            'money' => ['required', 'numeric', 'min:0', 'max:100000000', 'decimal:0,2'],
            'days', 'months', 'minutes', 'number' => ['required', 'integer', 'min:0', "max:{$this->max}"],
            'email' => ['required', 'email', 'max:190'],
            'switch' => ['required', 'in:on,off'],
            'optional' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:400'],
            'vat' => ['nullable', 'digits:10'],
            default => ['required', 'string', 'max:200'],
        };
    }

    /** Money arrives in rand and is kept in whole cents. */
    public function store(mixed $value): string|int|float
    {
        return match ($this->type) {
            'money' => (int) round(((float) $value) * 100),
            'percent' => round((float) $value, 2),
            'days', 'months', 'minutes', 'number' => (int) $value,
            default => trim((string) $value),
        };
    }

    public function show(mixed $value): string
    {
        return match ($this->type) {
            'money' => 'R'.number_format(((int) $value) / 100, ((int) $value) % 100 === 0 ? 0 : 2, '.', ','),
            'percent' => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.').'%',
            'days', 'months', 'minutes' => $value.' '.((int) $value === 1 ? rtrim($this->type, 's') : $this->type),
            'switch' => $value === 'on' ? 'On' : 'Off',
            'optional', 'notes', 'vat' => trim((string) $value) === '' ? 'Empty' : (string) $value,
            default => (string) $value,
        };
    }
}
