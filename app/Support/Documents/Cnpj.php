<?php

namespace App\Support\Documents;

/**
 * Brazilian company document (CNPJ) helper.
 *
 * Keeps the validation and normalization rules in one place so both the
 * business actions and the validation layer reuse the exact same logic.
 */
class Cnpj
{
    /**
     * Strip every non-digit character, returning null when nothing is left.
     */
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return $digits === '' ? null : $digits;
    }

    /**
     * Validate a CNPJ (accepts punctuation). Empty values are invalid here;
     * callers that treat the field as optional must skip empty input first.
     */
    public static function isValid(?string $value): bool
    {
        $digits = self::normalize($value);

        if ($digits === null || strlen($digits) !== 14) {
            return false;
        }

        // Reject repeated-digit sequences such as 00000000000000.
        if (preg_match('/^(\d)\1{13}$/', $digits) === 1) {
            return false;
        }

        $firstCheckDigit = self::checkDigit(
            substr($digits, 0, 12),
            [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2],
        );

        if ((int) $digits[12] !== $firstCheckDigit) {
            return false;
        }

        $secondCheckDigit = self::checkDigit(
            substr($digits, 0, 13),
            [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2],
        );

        return (int) $digits[13] === $secondCheckDigit;
    }

    /**
     * Format a CNPJ (or any digit string) as 00.000.000/0000-00 when possible.
     */
    public static function format(?string $value): ?string
    {
        $digits = self::normalize($value);

        if ($digits === null || strlen($digits) !== 14) {
            return $digits;
        }

        return sprintf(
            '%s.%s.%s/%s-%s',
            substr($digits, 0, 2),
            substr($digits, 2, 3),
            substr($digits, 5, 3),
            substr($digits, 8, 4),
            substr($digits, 12, 2),
        );
    }

    /**
     * Compute a CNPJ check digit for the given base.
     *
     * @param  array<int, int>  $weights
     */
    private static function checkDigit(string $base, array $weights): int
    {
        $sum = 0;

        foreach ($weights as $index => $weight) {
            $sum += (int) $base[$index] * $weight;
        }

        $remainder = $sum % 11;

        return $remainder < 2 ? 0 : 11 - $remainder;
    }
}
