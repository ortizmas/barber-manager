<?php

namespace App\Actions\Tenants;

use App\Actions\Tenants\Concerns\NormalizesTenantData;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Registers a new company.
 *
 * Normalizes the payload (unique slug, CNPJ, status, timezone, currency) and
 * applies the platform defaults, always inside a transaction so a partially
 * created company is never persisted.
 */
class CreateTenant
{
    use NormalizesTenantData;

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data): Tenant
    {
        $attributes = $this->normalizeTenantData($data);

        if (! isset($attributes['name'])) {
            throw new InvalidArgumentException('O nome da empresa é obrigatório.');
        }

        $attributes['slug'] = $this->uniqueSlug($attributes['slug'] ?? Str::slug($attributes['name']));
        $attributes['status'] ??= TenantStatus::Active->value;
        $attributes['timezone'] ??= config('tenant.defaults.timezone');
        $attributes['currency'] ??= config('tenant.defaults.currency');

        if (blank($attributes['trial_ends_at'] ?? null)) {
            $attributes['trial_ends_at'] = $this->defaultTrialEndsAt();
        }

        return DB::transaction(fn (): Tenant => Tenant::create($attributes));
    }

    protected function defaultTrialEndsAt(): ?\DateTimeInterface
    {
        $days = (int) config('tenant.trial_days');

        return $days > 0 ? now('UTC')->addDays($days) : null;
    }
}
