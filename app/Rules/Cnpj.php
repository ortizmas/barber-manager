<?php

namespace App\Rules;

use App\Support\Documents\Cnpj as CnpjDocument;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates a CNPJ. Empty values pass, so the rule can be attached to optional
 * fields without requiring a separate "nullable" check.
 */
class Cnpj implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value) || ! CnpjDocument::isValid($value)) {
            $fail('O campo :attribute deve conter um CNPJ válido.');
        }
    }
}
