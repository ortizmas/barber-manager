<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserTenantLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_without_a_company_does_not_receive_master_access(): void
    {
        $user = User::factory()->create();

        $this->assertNull($user->tenant_id);
        $this->assertFalse($user->isMaster());
        $this->assertNull($user->tenant);
    }

    public function test_user_can_be_linked_to_a_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->forTenant($tenant)->create();

        $this->assertFalse($user->isMaster());
        $this->assertTrue($user->tenant->is($tenant));
        $this->assertTrue($tenant->users->contains($user));
    }

    public function test_user_can_be_linked_to_multiple_branches_of_same_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->forTenant($tenant)->create();

        $first = Branch::factory()->forTenant($tenant)->create(['name' => 'Matriz']);
        $second = Branch::factory()->forTenant($tenant)->create(['name' => 'Filial']);

        $user->branches()->attach([$first->id, $second->id]);

        app(TenantContext::class)->run($tenant, function () use ($user): void {
            $this->assertCount(2, $user->fresh()->branches);
        });
    }

    public function test_inactive_user_state(): void
    {
        $user = User::factory()->inactive()->create();

        $this->assertFalse($user->is_active);
    }
}
