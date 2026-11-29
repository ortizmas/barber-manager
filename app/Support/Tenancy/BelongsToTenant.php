<?php

namespace App\Support\Tenancy;

use App\Exceptions\TenantNotResolvedException;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Applied to every model that belongs to a tenant.
 *
 * - Adds the {@see TenantScope} global scope so reads never cross tenants.
 * - Fills tenant_id on creation from the current context and fails safely
 *   when there is no tenant to attach the record to.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            if ($model->getAttribute('tenant_id') !== null) {
                return;
            }

            $context = app(TenantContext::class);

            if (! $context->has()) {
                throw TenantNotResolvedException::forModel(static::class);
            }

            $model->setAttribute('tenant_id', $context->id());
        });
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
