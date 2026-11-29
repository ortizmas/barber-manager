<?php

namespace Tests\Feature\Filament;

use App\Enums\Role;
use App\Filament\Resources\Tenants\Pages\CreateTenant;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\TenantOwnerInvitation;
use App\Support\Tenancy\TenantScope;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class TenantOnboardingPanelTest extends TestCase
{
    use RefreshDatabase;

    private function master(): User
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();
        $user->assignRole(Role::Master->value);

        return $user;
    }

    public function test_the_tenant_form_pages_render_for_the_master(): void
    {
        $master = $this->master();
        $tenant = Tenant::factory()->create();

        $this->actingAs($master)->get('/admin/tenants/create')->assertOk();
        $this->actingAs($master)->get('/admin/tenants/'.$tenant->slug.'/edit')->assertOk();
    }

    public function test_registering_a_company_through_the_panel_onboards_it(): void
    {
        Notification::fake();

        $this->actingAs($this->master());

        Livewire::test(CreateTenant::class)
            ->fillForm([
                'name' => 'Barbearia Painel',
                'slug' => 'barbearia-painel',
                'owner_name' => 'Maria Silva',
                'owner_email' => 'maria@painel.test',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $tenant = Tenant::query()->where('slug', 'barbearia-painel')->first();

        $this->assertNotNull($tenant);
        $this->assertNotNull($tenant->trial_ends_at);

        $branch = Branch::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenant->id)
            ->first();

        $this->assertNotNull($branch);
        $this->assertSame('Barbearia Painel', $branch->name);

        $owner = User::query()->where('email', 'maria@painel.test')->first();

        $this->assertNotNull($owner);
        $this->assertSame($tenant->id, $owner->tenant_id);
        $this->assertTrue($owner->hasRole(Role::Owner->value));

        Notification::assertSentTo($owner, TenantOwnerInvitation::class);
    }

    public function test_the_owner_email_must_be_unique(): void
    {
        Notification::fake();

        User::factory()->create(['email' => 'maria@painel.test']);

        $this->actingAs($this->master());

        Livewire::test(CreateTenant::class)
            ->fillForm([
                'name' => 'Barbearia Colisão',
                'slug' => 'barbearia-colisao',
                'owner_name' => 'Maria Silva',
                'owner_email' => 'maria@painel.test',
            ])
            ->call('create')
            ->assertHasFormErrors(['owner_email']);
    }

    public function test_an_invalid_document_is_rejected_by_the_form(): void
    {
        $this->actingAs($this->master());

        Livewire::test(CreateTenant::class)
            ->fillForm([
                'name' => 'Barbearia Documento',
                'slug' => 'barbearia-documento',
                'document' => '11.222.333/0001-82',
                'owner_name' => 'Maria Silva',
                'owner_email' => 'maria@documento.test',
            ])
            ->call('create')
            ->assertHasFormErrors(['document']);
    }
}
