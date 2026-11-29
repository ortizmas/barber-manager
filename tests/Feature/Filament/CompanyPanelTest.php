<?php

namespace Tests\Feature\Filament;

use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_the_company_login(): void
    {
        $tenant = Tenant::factory()->create();

        $this->get('/painel/'.$tenant->slug)->assertRedirect('/painel/login');
    }

    public function test_the_company_login_page_is_accessible_to_guests(): void
    {
        $this->get('/painel/login')->assertOk();
    }

    public function test_a_company_user_can_access_their_panel(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->forTenant($tenant)->create();

        $this->actingAs($user)
            ->get('/painel/'.$tenant->slug)
            ->assertOk();
    }

    public function test_a_company_user_cannot_enter_another_company(): void
    {
        $own = Tenant::factory()->create();
        $other = Tenant::factory()->create();

        $user = User::factory()->forTenant($own)->create();

        $this->actingAs($user)
            ->get('/painel/'.$other->slug)
            ->assertNotFound();
    }

    public function test_a_master_user_is_denied_access_to_the_company_panel(): void
    {
        $tenant = Tenant::factory()->create();
        $master = User::factory()->create();

        $this->actingAs($master)
            ->get('/painel/'.$tenant->slug)
            ->assertForbidden();
    }

    public function test_an_inactive_company_user_is_denied_access_to_the_panel(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->forTenant($tenant)->inactive()->create();

        $this->actingAs($user)
            ->get('/painel/'.$tenant->slug)
            ->assertForbidden();
    }

    public function test_a_user_of_an_inactive_company_is_denied_access(): void
    {
        $tenant = Tenant::factory()->inactive()->create();
        $user = User::factory()->forTenant($tenant)->create();

        $this->actingAs($user)
            ->get('/painel/'.$tenant->slug)
            ->assertNotFound();
    }

    public function test_the_company_panel_url_includes_the_company_slug(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'barbearia-central']);

        $this->assertSame(
            url('/painel/barbearia-central'),
            Filament::getPanel('app')->getUrl($tenant),
        );
    }
}
