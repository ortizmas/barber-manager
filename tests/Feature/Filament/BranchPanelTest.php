<?php

namespace Tests\Feature\Filament;

use App\Enums\Role;
use App\Filament\Resources\Branches\BranchResource;
use App\Filament\Resources\Branches\Pages\CreateBranch;
use App\Filament\Resources\Branches\Pages\EditBranch;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantScope;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BranchPanelTest extends TestCase
{
    use RefreshDatabase;

    private function master(): User
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();
        $user->assignRole(Role::Master->value);

        return $user;
    }

    public function test_the_branch_pages_render_for_the_master(): void
    {
        $master = $this->master();
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->forTenant($tenant)->create();

        $this->actingAs($master)->get('/admin/branches')->assertOk();
        $this->actingAs($master)->get('/admin/branches/create')->assertOk();
        $this->actingAs($master)->get('/admin/branches/'.$branch->id.'/edit')->assertOk();
    }

    public function test_the_master_registers_a_branch_for_a_company(): void
    {
        $master = $this->master();
        $tenant = Tenant::factory()->create();

        $this->actingAs($master);

        Livewire::test(CreateBranch::class)
            ->fillForm([
                'tenant_id' => $tenant->id,
                'name' => 'Unidade Nova',
                'state' => 'sp',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $branch = Branch::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenant->id)
            ->where('name', 'Unidade Nova')
            ->first();

        $this->assertNotNull($branch);
        $this->assertSame($tenant->id, $branch->tenant_id);
        $this->assertSame('SP', $branch->state);
    }

    public function test_the_branch_name_must_be_unique_per_company_in_the_form(): void
    {
        $master = $this->master();
        $tenant = Tenant::factory()->create();
        Branch::factory()->forTenant($tenant)->create(['name' => 'Matriz']);

        $this->actingAs($master);

        Livewire::test(CreateBranch::class)
            ->fillForm([
                'tenant_id' => $tenant->id,
                'name' => 'Matriz',
            ])
            ->call('create')
            ->assertHasFormErrors(['name']);
    }

    public function test_the_master_edits_a_branch(): void
    {
        $master = $this->master();
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->forTenant($tenant)->create(['name' => 'Matriz']);

        $this->actingAs($master);

        Livewire::test(EditBranch::class, ['record' => $branch->id])
            ->fillForm(['city' => 'Recife'])
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = Branch::withoutGlobalScope(TenantScope::class)->findOrFail($branch->id);

        $this->assertSame('Recife', $fresh->city);
        $this->assertSame('Matriz', $fresh->name);
        $this->assertSame($tenant->id, $fresh->tenant_id);
    }

    public function test_the_branch_resource_is_not_scoped_by_the_master_panel(): void
    {
        $this->master();

        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->forTenant($tenant)->create();

        $record = BranchResource::getEloquentQuery()->whereKey($branch->id)->first();

        $this->assertNotNull($record);
    }
}
