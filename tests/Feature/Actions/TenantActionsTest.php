<?php

namespace Tests\Feature\Actions;

use App\Actions\Tenants\CreateTenant;
use App\Actions\Tenants\UpdateTenant;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class TenantActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_tenant_applies_platform_defaults(): void
    {
        $tenant = app(CreateTenant::class)->handle(['name' => 'Barbearia Central']);

        $this->assertSame('Barbearia Central', $tenant->name);
        $this->assertSame('barbearia-central', $tenant->slug);
        $this->assertSame(TenantStatus::Active, $tenant->status);
        $this->assertSame('America/Sao_Paulo', $tenant->timezone);
        $this->assertSame('BRL', $tenant->currency);
        $this->assertNotNull($tenant->trial_ends_at);
        $this->assertTrue($tenant->trial_ends_at->isFuture());
    }

    public function test_create_tenant_respects_the_informed_values(): void
    {
        $tenant = app(CreateTenant::class)->handle([
            'name' => 'Filial Sul',
            'slug' => 'Filial Sul!!',
            'status' => TenantStatus::Suspended->value,
            'timezone' => 'America/Belem',
            'currency' => 'usd',
        ]);

        $this->assertSame('filial-sul', $tenant->slug);
        $this->assertSame(TenantStatus::Suspended, $tenant->status);
        $this->assertSame('America/Belem', $tenant->timezone);
        $this->assertSame('USD', $tenant->currency);
    }

    public function test_slug_is_made_unique(): void
    {
        Tenant::factory()->create(['slug' => 'barbearia-central']);

        $tenant = app(CreateTenant::class)->handle(['name' => 'Barbearia Central']);

        $this->assertSame('barbearia-central-2', $tenant->slug);
    }

    public function test_document_is_normalized_when_valid(): void
    {
        $tenant = app(CreateTenant::class)->handle([
            'name' => 'Barbearia CNPJ',
            'document' => '11.222.333/0001-81',
        ]);

        $this->assertSame('11222333000181', $tenant->document);
    }

    public function test_create_tenant_rejects_an_invalid_document(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(CreateTenant::class)->handle([
            'name' => 'Barbearia Inválida',
            'document' => '11.222.333/0001-82',
        ]);
    }

    public function test_create_tenant_requires_a_name(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(CreateTenant::class)->handle(['name' => '   ']);
    }

    public function test_trial_can_be_disabled_by_configuration(): void
    {
        config()->set('tenant.trial_days', 0);

        $tenant = app(CreateTenant::class)->handle(['name' => 'Sem Teste']);

        $this->assertNull($tenant->trial_ends_at);
    }

    public function test_update_tenant_persists_only_the_informed_attributes(): void
    {
        $tenant = Tenant::factory()->create([
            'slug' => 'empresa-x',
            'timezone' => 'America/Sao_Paulo',
            'currency' => 'BRL',
        ]);

        app(UpdateTenant::class)->handle($tenant, ['currency' => 'usd', 'name' => 'Empresa X']);

        $tenant->refresh();

        $this->assertSame('Empresa X', $tenant->name);
        $this->assertSame('USD', $tenant->currency);
        $this->assertSame('America/Sao_Paulo', $tenant->timezone);
        $this->assertSame('empresa-x', $tenant->slug);
    }

    public function test_update_tenant_keeps_the_slug_unique(): void
    {
        Tenant::factory()->create(['slug' => 'ocupado']);
        $tenant = Tenant::factory()->create(['slug' => 'livre']);

        app(UpdateTenant::class)->handle($tenant, ['slug' => 'ocupado']);

        $this->assertSame('ocupado-2', $tenant->refresh()->slug);
    }
}
