<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Restricts every query of a tenant-owned model to the resolved tenant.
 *
 * When no tenant is resolved the scope returns no rows, so data never leaks
 * by accident. Cross-tenant access (e.g. the master panel) must opt out
 * explicitly via withoutGlobalScope(TenantScope::class).
 */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->has()) {
            $builder->where($model->qualifyColumn('tenant_id'), $context->id());

            return;
        }

        $builder->whereRaw('1 = 0');
    }
}
