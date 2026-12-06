<?php

namespace Tests\Feature\Filament;

use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class CompanySettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_the_owner_can_update_only_the_editable_fields_of_their_company(): void
    {
        $tenant = Tenant::factory()->create()->refresh();
        $other = Tenant::factory()->create()->refresh();
        $this->signIn($tenant, Role::Owner);

        $page = $this->get($this->settingsUrl($tenant))
            ->assertOk()
            ->assertSee('Configurações da empresa')
            ->assertSee($tenant->name)
            ->assertDontSee($other->name);

        $this->saveSettings($page, [
            'data.name' => 'Barbearia Central',
            'data.document' => '04.252.011/0001-10',
            'data.email' => 'contato@example.com',
            'data.privacy_contact_email' => 'privacidade@example.com',
            'data.phone' => '(11) 99999-0000',
            'data.timezone' => 'America/Manaus',
            'data.currency' => 'usd',
            'data.primary_color' => '#aabbcc',
            'data.secondary_color' => '#112233',
            'data.id' => $other->id,
            'data.tenant_id' => $other->id,
            'data.slug' => 'alterado',
            'data.status' => 'suspended',
            'data.logo_path' => 'outro-logo.png',
            'data.trial_ends_at' => '2030-01-01',
        ])->assertOk();

        $this->assertDatabaseHas('tenants', [
            'id' => $tenant->id,
            'name' => 'Barbearia Central',
            'document' => '04252011000110',
            'email' => 'contato@example.com',
            'privacy_contact_email' => 'privacidade@example.com',
            'phone' => '(11) 99999-0000',
            'timezone' => 'America/Manaus',
            'currency' => 'USD',
            'primary_color' => '#aabbcc',
            'secondary_color' => '#112233',
            'slug' => $tenant->slug,
            'status' => $tenant->status->value,
            'logo_path' => $tenant->logo_path,
            'trial_ends_at' => $tenant->trial_ends_at,
        ]);
        $this->assertSame($other->getAttributes(), $other->fresh()->getAttributes());
    }

    public function test_access_requires_permission_and_the_current_company(): void
    {
        $tenant = Tenant::factory()->create()->refresh();
        $other = Tenant::factory()->create()->refresh();

        $this->signIn($tenant, Role::Manager);
        $this->get($this->settingsUrl($tenant))->assertNotFound();

        $this->signIn($tenant, Role::Owner);
        $this->get($this->settingsUrl($other))->assertNotFound();
    }

    public function test_permission_is_checked_again_when_saving(): void
    {
        $tenant = Tenant::factory()->create()->refresh();
        $owner = $this->signIn($tenant, Role::Owner);
        $page = $this->get($this->settingsUrl($tenant))->assertOk();

        $owner->syncRoles(Role::Manager->value);

        $this->saveSettings($page, ['data.name' => 'Alterado'])->assertNotFound();
        $this->assertSame($tenant->name, $tenant->fresh()->name);
    }

    public function test_validation_blocks_invalid_fields_and_a_duplicate_cnpj(): void
    {
        $tenant = Tenant::factory()->create()->refresh();
        Tenant::factory()->create(['document' => '04252011000110']);
        $this->signIn($tenant, Role::Owner);
        $page = $this->get($this->settingsUrl($tenant))->assertOk();

        $response = $this->saveSettings($page, [
            'data.name' => '',
            'data.document' => '04.252.011/0001-10',
            'data.email' => 'inválido',
            'data.timezone' => 'Fuso/Inexistente',
            'data.currency' => '123',
            'data.public_booking_confirmation_minutes' => 0,
            'data.primary_color' => '#abc',
        ])->assertOk();

        $errors = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        foreach (['name', 'document', 'email', 'timezone', 'currency', 'primary_color', 'public_booking_confirmation_minutes'] as $field) {
            $this->assertArrayHasKey('data.'.$field, $errors);
        }

        $this->assertSame($tenant->getAttributes(), $tenant->fresh()->getAttributes());
    }

    public function test_owner_can_enable_only_their_own_public_booking_portal(): void
    {
        $tenant = Tenant::factory()->create()->refresh();
        $other = Tenant::factory()->create()->refresh();
        $portal = route('public-booking.show', ['tenant' => $tenant]);
        $this->get($portal)->assertNotFound();
        $this->signIn($tenant, Role::Owner);

        $page = $this->get($this->settingsUrl($tenant))->assertOk()->assertSee('Habilitar reservas pelo portal');
        $this->saveSettings($page, [
            'data.public_booking_enabled' => true,
            'data.public_booking_confirmation_minutes' => 120,
            'data.tenant_id' => $other->id,
        ])->assertOk();

        $this->assertTrue($tenant->fresh()->public_booking_enabled);
        $this->assertFalse($other->fresh()->public_booking_enabled);
        $this->assertSame(120, $tenant->fresh()->public_booking_confirmation_minutes);
        $this->assertNull($other->fresh()->public_booking_confirmation_minutes);
        $this->get($portal)->assertOk();
    }

    private function signIn(Tenant $tenant, Role $role): User
    {
        $user = User::factory()->forTenant($tenant)->create();
        $user->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    private function settingsUrl(Tenant $tenant): string
    {
        return '/painel/'.$tenant->slug.'/configuracoes';
    }

    private function saveSettings(TestResponse $page, array $updates): TestResponse
    {
        $document = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);
        $snapshot = $document->querySelector('form#form')->closest('[wire\\:snapshot]')->getAttribute('wire:snapshot');

        return $this->postJson(Livewire::getUpdateUri(), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => $updates,
                'calls' => [['path' => '', 'method' => 'save', 'params' => []]],
            ]],
        ], ['X-Livewire' => 'true']);
    }
}
