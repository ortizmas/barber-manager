<?php

namespace Tests\Feature\Filament;

use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the administrative layout (TASK-024): the shared Vite theme, the
 * brand font, the full width content area and the collapsible left sidebar
 * applied to both the Master (`admin`) and company (`app`) panels.
 */
class PanelThemeTest extends TestCase
{
    use RefreshDatabase;

    private const THEME = 'resources/css/filament/theme.css';

    public function test_both_panels_share_the_custom_vite_theme(): void
    {
        foreach (['admin', 'app'] as $panelId) {
            $this->assertSame(
                self::THEME,
                Filament::getPanel($panelId)->getViteTheme(),
            );
        }
    }

    public function test_both_panels_use_the_brand_font_and_layout(): void
    {
        foreach (['admin', 'app'] as $panelId) {
            $panel = Filament::getPanel($panelId);

            $this->assertSame('Instrument Sans', $panel->getFontFamily());
            $this->assertSame(Width::Full, $panel->getMaxContentWidth());
            $this->assertTrue($panel->isSidebarCollapsibleOnDesktop());
            $this->assertFalse($panel->hasTopNavigation());
        }
    }

    public function test_the_master_panel_exposes_the_platform_navigation_group(): void
    {
        $groups = Filament::getPanel('admin')->getNavigationGroups();

        $this->assertTrue(
            collect($groups)->contains(
                fn ($group): bool => $group->getLabel() === 'Plataforma',
            ),
        );
    }

    public function test_the_login_pages_render_with_the_compiled_theme(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('assets/theme-', escape: false);

        $this->get('/painel/login')
            ->assertOk()
            ->assertSee('assets/theme-', escape: false);
    }

    public function test_a_master_user_opens_the_themed_panel(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $master = User::factory()->create();
        $master->assignRole(Role::Master->value);

        $this->actingAs($master)
            ->get('/admin')
            ->assertOk()
            ->assertSee('assets/theme-', escape: false);
    }

    public function test_a_company_user_opens_the_themed_panel(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->forTenant($tenant)->create();

        $this->actingAs($user)
            ->get('/painel/'.$tenant->slug)
            ->assertOk()
            ->assertSee('assets/theme-', escape: false);
    }
}
