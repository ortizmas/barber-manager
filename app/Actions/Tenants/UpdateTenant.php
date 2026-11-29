<?php

namespace App\Actions\Tenants;

use App\Actions\Tenants\Concerns\NormalizesTenantData;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Updates an existing company.
 *
 * Only the informed attributes are normalized and persisted, keeping the
 * company's current configuration for everything else.
 */
class UpdateTenant
{
    use NormalizesTenantData;

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Tenant $tenant, array $data): Tenant
    {
        $attributes = $this->normalizeTenantData($data, $tenant);

        return DB::transaction(function () use ($tenant, $attributes): Tenant {
            $tenant->fill($attributes)->save();

            return $tenant;
        });
    }
}
