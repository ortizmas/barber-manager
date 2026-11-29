<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_belongs_to_a_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->forTenant($tenant)->create();

        $this->assertTrue($branch->tenant->is($tenant));
        $this->assertTrue($branch->is_active);

        app(TenantContext::class)->run($tenant, function () use ($tenant): void {
            $this->assertSame(1, $tenant->branches()->count());
        });
    }

    public function test_branch_name_is_unique_per_tenant(): void
    {
        $tenant = Tenant::factory()->create();

        Branch::factory()->forTenant($tenant)->create(['name' => 'Matriz']);

        $this->expectException(QueryException::class);

        Branch::factory()->forTenant($tenant)->create(['name' => 'Matriz']);
    }

    public function test_same_branch_name_is_allowed_across_tenants(): void
    {
        $first = Tenant::factory()->create();
        $second = Tenant::factory()->create();

        Branch::factory()->forTenant($first)->create(['name' => 'Centro']);
        Branch::factory()->forTenant($second)->create(['name' => 'Centro']);

        $this->assertSame(2, Branch::withoutGlobalScopes()->where('name', 'Centro')->count());

        app(TenantContext::class)->run($first, function (): void {
            $this->assertSame(1, Branch::where('name', 'Centro')->count());
        });
    }
}
