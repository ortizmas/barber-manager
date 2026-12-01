<?php

namespace App\Actions\Tenants;

use App\Actions\Tenants\Concerns\NormalizesTenantData;
use App\Models\Tenant;
use Illuminate\Support\Facades\Auth;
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
            if (array_key_exists('trial_ends_at', $attributes)) {
                $current = Tenant::withTrashed()->lockForUpdate()->findOrFail($tenant->id);
                $tenant->setRawAttributes($current->getAttributes(), sync: true);
            }

            $previousTrialEnd = $tenant->trial_ends_at;
            $tenant->fill($attributes)->saveOrFail();

            if ($tenant->wasChanged('trial_ends_at')) {
                DB::table('tenant_trial_changes')->insert([
                    'tenant_id' => $tenant->id,
                    'created_by' => Auth::id(),
                    'previous_ends_at' => $previousTrialEnd,
                    'new_ends_at' => $tenant->trial_ends_at,
                    'created_at' => now('UTC'),
                ]);
            }

            return $tenant;
        });
    }
}
