<?php

namespace App\Actions\Branches\Concerns;

use App\Models\Branch;
use App\Support\Documents\Cnpj;
use App\Support\Tenancy\TenantScope;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Normalization rules shared by the branch business actions.
 *
 * Only the attributes present in the given payload are processed, so the same
 * helper serves both creation (full payload) and update (partial payload)
 * without wiping absent fields. The company (`tenant_id`) is intentionally not
 * part of the accepted payload: the ownership of a branch is defined by the
 * caller, never by the form.
 */
trait NormalizesBranchData
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalizeBranchData(array $data, ?Branch $branch = null): array
    {
        $attributes = [];

        foreach (['name', 'document', 'email', 'phone', 'zip_code', 'address', 'number', 'complement', 'district', 'city', 'state', 'country', 'timezone', 'is_active'] as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }

            $attributes[$key] = match ($key) {
                'name' => $this->normalizeName($data[$key]),
                'document' => $this->normalizeDocument($data[$key]),
                'state' => $this->normalizeState($data[$key]),
                'country' => $this->normalizeCountry($data[$key]),
                'is_active' => (bool) $data[$key],
                default => $this->normalizeString($data[$key]),
            };
        }

        return $attributes;
    }

    protected function normalizeName(mixed $name): string
    {
        $name = $this->normalizeString($name);

        if ($name === null) {
            throw new InvalidArgumentException('O nome da unidade é obrigatório.');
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

    protected function normalizeState(mixed $state): ?string
    {
        $state = $this->normalizeString($state);

        return $state === null ? null : Str::upper(substr($state, 0, 2));
    }

    protected function normalizeCountry(mixed $country): string
    {
        $country = $this->normalizeString($country);

        return $country === null ? 'BR' : Str::upper(substr($country, 0, 2));
    }

    protected function normalizeString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * The database enforces a unique name per company, including soft deleted
     * rows. The same rule is checked here so the caller fails with a readable
     * message instead of a query exception.
     */
    protected function assertUniqueName(string $name, int $tenantId, ?Branch $ignore = null): void
    {
        $exists = Branch::withoutGlobalScope(TenantScope::class)
            ->withTrashed()
            ->where('tenant_id', $tenantId)
            ->where('name', $name)
            ->when($ignore !== null, fn ($query) => $query->whereKeyNot($ignore->getKey()))
            ->exists();

        if ($exists) {
            throw new InvalidArgumentException('Já existe uma unidade com este nome nesta empresa.');
        }
    }
}
