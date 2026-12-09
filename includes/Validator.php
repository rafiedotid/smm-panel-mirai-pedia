<?php

declare(strict_types=1);

final class Validator
{
    private array $errors = [];
    private array $data;

    public function __construct(private array $input)
    {
        $this->data = $input;
    }

    public function rule(string $field, string $label, string $rules): self
    {
        $value = $this->data[$field] ?? null;

        foreach (explode('|', $rules) as $rule) {
            $this->applyRule($field, $label, $value, $rule);
        }

        return $this;
    }

    private function applyRule(string $field, string $label, mixed $value, string $rule): void
    {
        if ($rule === 'required') {
            if ($value === null || trim((string) $value) === '') {
                $this->errors[$field] = "$label wajib diisi.";
            }
            return;
        }

        if ($rule === 'email') {
            if (trim((string) $value) !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $this->errors[$field] = "$label harus berupa email valid.";
            }
            return;
        }

        if ($rule === 'min:8') {
            if (strlen((string) $value) < 8) {
                $this->errors[$field] = "$label minimal 8 karakter.";
            }
            return;
        }

        if ($rule === 'numeric') {
            if (trim((string) $value) !== '' && !is_numeric($value)) {
                $this->errors[$field] = "$label harus berupa angka.";
            }
            return;
        }

        if (str_starts_with($rule, 'max_length:')) {
            $max = (int) substr($rule, 11);
            if (mb_strlen((string) $value) > $max) {
                $this->errors[$field] = "$label maksimal $max karakter.";
            }
        }
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function validated(): array
    {
        return $this->data;
    }
}