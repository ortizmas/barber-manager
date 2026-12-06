<?php

namespace App\Actions\Tenants\Concerns;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Support\Documents\Cnpj;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Normalization rules shared by the tenant business actions.
 *
 * Only the attributes present in the given payload are processed, so the same
 * helper serves both creation (full payload) and update (partial payload)
 * without wiping absent fields.
 */
trait NormalizesTenantData
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalizeTenantData(array $data, ?Tenant $tenant = null): array
    {
        $attributes = [];

        foreach (['name', 'slug', 'document', 'email', 'privacy_contact_email', 'phone', 'status', 'timezone', 'currency', 'primary_color', 'secondary_color', 'trial_ends_at', 'public_booking_enabled', 'public_booking_confirmation_minutes'] as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }

            $attributes[$key] = match ($key) {
                'name' => $this->normalizeName($data[$key]),
                'slug' => $this->uniqueSlug(Str::slug((string) $data[$key]), $tenant),
                'document' => $this->normalizeDocument($data[$key]),
                'status' => $this->normalizeStatus($data[$key]),
                'privacy_contact_email' => $this->normalizePrivacyContactEmail($data[$key]),
                'timezone' => $this->normalizeTimezone($data[$key]),
                'currency' => $this->normalizeCurrency($data[$key]),
                'trial_ends_at' => $this->normalizeTrialEnd($data[$key]),
                'public_booking_enabled' => filter_var($data[$key], FILTER_VALIDATE_BOOLEAN),
                'public_booking_confirmation_minutes' => $this->normalizeConfirmationMinutes($data[$key]),
                default => $this->normalizeString($data[$key]),
            };
        }

        return $attributes;
    }

    private function normalizeConfirmationMinutes(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $data = Validator::make(['data' => ['public_booking_confirmation_minutes' => $value]], [
            'data.public_booking_confirmation_minutes' => ['required', 'integer', 'between:1,'.Tenant::MAX_CONFIRMATION_MINUTES],
        ], [], ['data.public_booking_confirmation_minutes' => 'prazo para confirmar'])->validate();

        return (int) $data['data']['public_booking_confirmation_minutes'];
    }

    private function normalizePrivacyContactEmail(mixed $value): ?string
    {
        $email = is_string($value) ? trim($value) : $value;

        if ($email === null || $email === '') {
            return null;
        }

        if (! is_string($email) || strlen($email) > 255 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['data.privacy_contact_email' => 'Informe um e-mail de privacidade válido.']);
        }

        return $email;
    }

    private function normalizeTrialEnd(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->utc()->toDateTimeString();
        }

        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (is_string($value)) {
            $value = trim($value);
            foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'] as $format) {
                if (CarbonImmutable::canBeCreatedFromFormat($value, $format) && ! str_starts_with($value, '0000')) {
                    $date = CarbonImmutable::createFromFormat('!'.$format, $value, 'UTC');
                    if ($date->format($format) === $value) {
                        return $date->toDateTimeString();
                    }
                }
            }
        }

        throw ValidationException::withMessages(['data.trial_ends_at' => 'Informe um fim de teste válido.']);
    }

    protected function normalizeName(mixed $name): string
    {
        $name = $this->normalizeString($name);

        if ($name === null) {
            throw new InvalidArgumentException('O nome da empresa é obrigatório.');
        }

        return $name;
    }

    protected function normalizeDocument(mixed $document): ?string
    {
        if (blank($document)) {
            return null;
        }

        if (! is_string($document) || ! Cnpj::isValid($document)) {
            throw new InvalidArgumentException('O CNPJ informado é inválido.');
        }

        return Cnpj::normalize($document);
    }

    protected function normalizeStatus(mixed $status): string
    {
        if ($status instanceof TenantStatus) {
            return $status->value;
        }

        if (is_string($status) && TenantStatus::tryFrom($status) !== null) {
            return $status;
        }

        return TenantStatus::Active->value;
    }

    protected function normalizeTimezone(mixed $timezone): string
    {
        return $this->normalizeString($timezone) ?? (string) config('tenant.defaults.timezone');
    }

    protected function normalizeCurrency(mixed $currency): string
    {
        $currency = $this->normalizeString($currency);

        return $currency === null
            ? (string) config('tenant.defaults.currency')
            : Str::upper(substr($currency, 0, 3));
    }

    protected function normalizeString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    protected function uniqueSlug(string $slug, ?Tenant $ignore = null): string
    {
        $slug = $slug === '' ? 'empresa' : $slug;
        $candidate = $slug;
        $suffix = 2;

        while ($this->slugExists($candidate, $ignore)) {
            $candidate = $slug.'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    protected function slugExists(string $slug, ?Tenant $ignore): bool
    {
        return Tenant::withTrashed()
            ->when($ignore !== null, fn ($query) => $query->whereKeyNot($ignore->getKey()))
            ->where('slug', $slug)
            ->exists();
    }
}
