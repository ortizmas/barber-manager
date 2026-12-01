<?php

namespace App\Actions\Branches;

use App\Actions\Branches\Concerns\NormalizesBranchData;
use App\Enums\PlanLimit;
use App\Models\Branch;
use App\Models\Tenant;
use App\Services\Subscriptions\PlanAccess;
use InvalidArgumentException;

/**
 * Registers a new branch (unidade) for a company.
 *
 * The company is always defined by the caller — never read from the payload —
 * and the branch is created inside a transaction so a partially created record
 * is never persisted.
 */
class CreateBranch
{
    use NormalizesBranchData;

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Tenant $tenant, array $data): Branch
    {
        $attributes = $this->normalizeBranchData($data);

        if (! isset($attributes['name'])) {
            throw new InvalidArgumentException('O nome da unidade é obrigatório.');
        }

        $attributes['tenant_id'] = $tenant->getKey();

        $this->assertUniqueName($attributes['name'], (int) $tenant->getKey());

        return app(PlanAccess::class)->createWithinLimit($tenant, PlanLimit::Branches, 'data.name', fn (): Branch => Branch::create($attributes));
    }
}
