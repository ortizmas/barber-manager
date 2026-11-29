<?php

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_is_created_with_defaults(): void
    {
        $tenant = Tenant::factory()->create();

        $this->assertDatabaseHas('tenants', ['id' => $tenant->id]);
        $this->assertSame(TenantStatus::Active, $tenant->status);
        $this->assertSame('America/Sao_Paulo', $tenant->timezone);
        $this->assertSame('BRL', $tenant->currency);
        $this->assertTrue($tenant->isActive());
    }

    public function test_tenant_route_key_is_slug(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'barbearia-central']);

        $this->assertSame('slug', $tenant->getRouteKeyName());
        $this->assertSame('barbearia-central', $tenant->getRouteKey());
    }

    public function test_inactive_tenant_is_not_active(): void
    {
        $tenant = Tenant::factory()->inactive()->create();

        $this->assertSame(TenantStatus::Inactive, $tenant->status);
        $this->assertFalse($tenant->isActive());
    }

    public function test_trial_state(): void
    {
        $onTrial = Tenant::factory()->onTrial()->create();
        $regular = Tenant::factory()->create();

        $this->assertTrue($onTrial->isOnTrial());
        $this->assertFalse($regular->isOnTrial());
    }
}
