<?php

namespace App\Actions\Branches;

use App\Actions\Branches\Concerns\NormalizesBranchData;
use App\Models\Branch;
use Illuminate\Support\Facades\DB;

/**
 * Updates an existing branch.
 *
 * Only the informed attributes are normalized and persisted, and the branch
 * can never be moved to another company: ownership is immutable once created.
 */
class UpdateBranch
{
    use NormalizesBranchData;

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Branch $branch, array $data): Branch
    {
        $attributes = $this->normalizeBranchData($data, $branch);

        if (isset($attributes['name'])) {
            $this->assertUniqueName($attributes['name'], (int) $branch->tenant_id, $branch);
        }

        return DB::transaction(function () use ($branch, $attributes): Branch {
            $branch->fill($attributes)->save();

            return $branch;
        });
    }
}
