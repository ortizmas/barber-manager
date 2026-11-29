<?php

namespace App\Support;

final class FinancialAmount
{
    public const NON_NEGATIVE_RULES = ['bail', 'required', 'string', 'regex:/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/', 'numeric'];

    public const RULES = [...self::NON_NEGATIVE_RULES, 'gt:0'];

    public static function normalize(mixed $value): mixed
    {
        return is_string($value) ? str_replace(',', '.', trim($value)) : $value;
    }

    public static function decimal(string $validated): string
    {
        [$integer, $fraction] = array_pad(explode('.', $validated), 2, '');

        return (ltrim($integer, '0') ?: '0').'.'.str_pad($fraction, 2, '0');
    }
}
