<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Illuminate\Http\Request;

/**
 * Resolves the tenant for the current request.
 *
 * Resolution order:
 *  1. Route parameter `tenant` (a Tenant instance or its slug).
 *  2. The authenticated user's tenant.
 */
class TenantResolver
{
    public function resolve(Request $request): ?Tenant
    {
        $routeTenant = $request->route('tenant');

        if ($routeTenant instanceof Tenant) {
            return $routeTenant;
        }

        if (is_string($routeTenant) && $routeTenant !== '') {
            return Tenant::query()->where('slug', $routeTenant)->first();
        }

        $user = $request->user();

        if ($user !== null && $user->tenant_id !== null) {
            return Tenant::query()->find($user->tenant_id);
        }

        return null;
    }
}
