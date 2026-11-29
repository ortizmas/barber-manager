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

    public static function normalizeRegistration(?string $value): ?string
    {
        $registration = strtoupper(trim($value ?? ''));

        if (! preg_match('/\A(?:[A-Z0-9]{12}[0-9]{2}|[A-Z0-9]{2}\.[A-Z0-9]{3}\.[A-Z0-9]{3}\/[A-Z0-9]{4}-[0-9]{2})\z/', $registration)) {
            return null;
        }

        return str_replace(['.', '/', '-'], '', $registration);
    }

    /**
     * Validate a CNPJ (accepts punctuation). Empty values are invalid here;
     * callers that treat the field as optional must skip empty input first.
     */
    public static function isValid(?string $value, bool $allowAlphanumeric = false): bool
    {
        $registration = $allowAlphanumeric ? self::normalizeRegistration($value) : self::normalize($value);

        if ($registration === null || strlen($registration) !== 14) {
            return false;
        }

        // Reject repeated-digit sequences such as 00000000000000.
        if (preg_match('/^(\d)\1{13}$/', $registration) === 1) {
            return false;
        }

        $firstCheckDigit = self::checkDigit(
            substr($registration, 0, 12),
            [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2],
        );

        if ((int) $registration[12] !== $firstCheckDigit) {
            return false;
        }

        $secondCheckDigit = self::checkDigit(
            substr($registration, 0, 13),
            [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2],
        );

        return (int) $registration[13] === $secondCheckDigit;
    }

    /**
     * Format a CNPJ (or any digit string) as 00.000.000/0000-00 when possible.
     */
    public static function format(?string $value, bool $allowAlphanumeric = false): ?string
    {
        $registration = $allowAlphanumeric ? self::normalizeRegistration($value) : self::normalize($value);

        if ($registration === null || strlen($registration) !== 14) {
            return $registration;
        }

        return sprintf(
            '%s.%s.%s/%s-%s',
            substr($registration, 0, 2),
            substr($registration, 2, 3),
            substr($registration, 5, 3),
            substr($registration, 8, 4),
            substr($registration, 12, 2),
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
            $sum += (ord($base[$index]) - 48) * $weight;
        }

        $remainder = $sum % 11;

        return $remainder < 2 ? 0 : 11 - $remainder;
    }
}
