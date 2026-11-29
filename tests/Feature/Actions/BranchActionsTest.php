<?php

namespace Tests\Feature\Actions;

use App\Actions\Branches\CreateBranch;
use App\Actions\Branches\UpdateBranch;
use App\Models\Branch;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class BranchActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_branch_links_it_to_the_given_company(): void
    {
        $tenant = Tenant::factory()->create();

        $branch = app(CreateBranch::class)->handle($tenant, [
            'name' => 'Matriz',
            'city' => 'São Paulo',
            'state' => 'sp',
            'country' => 'br',
        ]);

        $this->assertSame($tenant->id, $branch->tenant_id);
        $this->assertSame('Matriz', $branch->name);
        $this->assertSame('SP', $branch->state);
        $this->assertSame('BR', $branch->country);

        $fresh = Branch::withoutGlobalScope(TenantScope::class)->findOrFail($branch->id);

        $this->assertTrue($fresh->is_active);
    }

    public function test_create_branch_ignores_the_tenant_id_from_the_payload(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();

        $branch = app(CreateBranch::class)->handle($tenant, [
            'name' => 'Filial',
            'tenant_id' => $other->id,
        ]);

        $this->assertSame($tenant->id, $branch->tenant_id);
    }

    public function test_create_branch_requires_a_name(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(CreateBranch::class)->handle(Tenant::factory()->create(), ['name' => '   ']);
    }

    public function test_create_branch_rejects_a_duplicate_name_in_the_same_company(): void
    {
        $tenant = Tenant::factory()->create();
        Branch::factory()->forTenant($tenant)->create(['name' => 'Matriz']);

        $this->expectException(InvalidArgumentException::class);

        app(CreateBranch::class)->handle($tenant, ['name' => 'Matriz']);
    }

    public function test_create_branch_rejects_a_name_used_by_a_soft_deleted_branch(): void
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->forTenant($tenant)->create(['name' => 'Matriz']);
        $branch->delete();

        $this->expectException(InvalidArgumentException::class);

        app(CreateBranch::class)->handle($tenant, ['name' => 'Matriz']);
    }

    public function test_the_same_name_is_allowed_across_companies(): void
    {
        $first = Tenant::factory()->create();
        $second = Tenant::factory()->create();

        $a = app(CreateBranch::class)->handle($first, ['name' => 'Centro']);
        $b = app(CreateBranch::class)->handle($second, ['name' => 'Centro']);

        $this->assertSame('Centro', $a->name);
        $this->assertSame('Centro', $b->name);
        $this->assertNotSame($a->tenant_id, $b->tenant_id);
    }

    public function test_create_branch_accepts_and_normalizes_a_valid_document(): void
    {
        $branch = app(CreateBranch::class)->handle(Tenant::factory()->create(), [
            'name' => 'Matriz',
            'document' => '11.222.333/0001-81',
        ]);

        $this->assertSame('11222333000181', $branch->document);
    }

    public function test_create_branch_rejects_an_invalid_document(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(CreateBranch::class)->handle(Tenant::factory()->create(), [
            'name' => 'Matriz',
            'document' => '11.222.333/0001-82',
        ]);
    }

    public function test_update_branch_persists_only_the_informed_attributes(): void
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->forTenant($tenant)->create([
            'name' => 'Matriz',
            'city' => 'São Paulo',
            'state' => 'SP',
        ]);

        app(UpdateBranch::class)->handle($branch, ['city' => 'Campinas']);

        app(TenantContext::class)->run($tenant, function () use ($branch, $tenant): void {
            $branch->refresh();

            $this->assertSame('Campinas', $branch->city);
            $this->assertSame('Matriz', $branch->name);
            $this->assertSame('SP', $branch->state);
            $this->assertSame($tenant->id, $branch->tenant_id);
        });
    }

    public function test_update_branch_keeps_the_name_unique_per_company(): void
    {
        $tenant = Tenant::factory()->create();
        Branch::factory()->forTenant($tenant)->create(['name' => 'Matriz']);
        $branch = Branch::factory()->forTenant($tenant)->create(['name' => 'Filial']);

        $this->expectException(InvalidArgumentException::class);

        app(UpdateBranch::class)->handle($branch, ['name' => 'Matriz']);
    }

    public function test_update_branch_allows_keeping_its_own_name(): void
    {
        $branch = Branch::factory()->forTenant(Tenant::factory()->create())->create(['name' => 'Matriz']);

        app(UpdateBranch::class)->handle($branch, ['name' => 'Matriz', 'city' => 'Santos']);

        $fresh = Branch::withoutGlobalScope(TenantScope::class)->findOrFail($branch->id);

        $this->assertSame('Matriz', $fresh->name);
        $this->assertSame('Santos', $fresh->city);
    }
}
