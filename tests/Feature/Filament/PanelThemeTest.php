<?php

namespace Tests\Feature\Filament;

use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Dom\HTMLDocument;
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

    public function test_company_sidebar_groups_routes_and_marks_the_current_section(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $tenant = Tenant::factory()->create();
        $owner = User::factory()->forTenant($tenant)->create()->assignRole(Role::Owner->value);
        $base = '/painel/'.$tenant->slug;
        $page = $this->actingAs($owner)->get($base.'/agenda')->assertOk();
        $document = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);

        foreach ([
            'Agendamentos' => '/agenda',
            'Cadastros' => '/clientes',
            'Financeiro' => '/caixa',
            'Relatórios' => '/relatorios-financeiros',
            'Estoque' => '/produtos',
            'Fidelidade' => '/cupons',
            'Empresa' => '/configuracoes',
        ] as $group => $path) {
            $tab = $document->querySelector('.fi-main-sidebar [data-group-label="'.$group.'"]');
            $this->assertNotNull($tab, $group);
            $button = $tab->querySelector('button[aria-label="'.$group.'"][aria-controls]');
            $this->assertNotNull($button, $group);
            $items = $document->getElementById($button->getAttribute('aria-controls'));
            $this->assertNotNull($items?->querySelector('a[href$="'.$base.$path.'"]'), $path);
        }

        $this->assertNotNull($document->querySelector('.fi-main-sidebar .fi-sidebar-group.fi-active[data-group-label="Agendamentos"]'));
        $settings = $this->get($base.'/configuracoes')->assertOk();
        $settingsDocument = HTMLDocument::createFromString($settings->getContent(), LIBXML_NOERROR);
        $this->assertNotNull($settingsDocument->querySelector('.fi-main-sidebar .fi-sidebar-group.fi-active[data-group-label="Empresa"]'));

    }

    public function test_company_sidebar_hides_groups_without_permitted_destinations(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $tenant = Tenant::factory()->create();
        $receptionist = User::factory()->forTenant($tenant)->create()->assignRole(Role::Receptionist->value);
        $limited = $this->actingAs($receptionist)->get('/painel/'.$tenant->slug)->assertOk();
        $limited->assertDontSee('data-group-label="Fidelidade"', escape: false)
            ->assertDontSee('data-group-label="Empresa"', escape: false);
    }

    public function test_overviews_show_shortcuts_only_for_accessible_destinations(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $tenant = Tenant::factory()->create(['public_booking_enabled' => true]);
        $barber = User::factory()->forTenant($tenant)->create()->assignRole(Role::Barber->value);
        $base = '/painel/'.$tenant->slug;

        $company = $this->actingAs($barber)->get($base)->assertOk()
            ->assertSee('Visão geral da barbearia')->assertSee('Acesso rápido')->assertDontSee('Novo agendamento');
        $document = HTMLDocument::createFromString($company->getContent(), LIBXML_NOERROR);
        $shortcuts = $document->querySelector('.fi-wi-quick-access');
        $this->assertNotNull($shortcuts);
        $this->assertNotNull($shortcuts->querySelector('a[href$="'.$base.'/agenda"]'));
        $this->assertNotNull($shortcuts->querySelector('a[href$="'.$base.'/clientes"]'));
        $this->assertSame(2, $shortcuts->querySelectorAll('a')->length);
        $this->assertNull($document->querySelector('.fi-main-sidebar [data-group-label="Relatórios"]'));
        $this->assertNotNull($document->querySelector('.fi-main-sidebar a[href$="/agendar/'.$tenant->slug.'"][target="_blank"]'));

        $owner = User::factory()->forTenant($tenant)->create()->assignRole(Role::Owner->value);
        $this->actingAs($owner)->get($base)->assertOk()
            ->assertSee('Novo agendamento')
            ->assertSee($base.'/agenda?action=book');

        $master = User::factory()->create()->assignRole(Role::Master->value);
        $platform = $this->actingAs($master)->get('/admin')->assertOk()
            ->assertSee('Visão geral da plataforma')->assertSee('Acesso rápido')->assertSee('Criar empresa');
        $document = HTMLDocument::createFromString($platform->getContent(), LIBXML_NOERROR);
        $shortcuts = $document->querySelector('.fi-wi-quick-access');
        $this->assertNotNull($shortcuts?->querySelector('a[href$="/admin/assinaturas"]'));
        $this->assertSame(5, $shortcuts?->querySelectorAll('a')->length);
    }

    public function test_master_sidebar_keeps_platform_users_and_commercial_routes_in_separate_groups(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $master = User::factory()->create()->assignRole(Role::Master->value);
        $page = $this->actingAs($master)->get('/admin/assinaturas')->assertOk();
        $document = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);

        foreach (['Plataforma' => '/admin/tenants', 'Usuários' => '/admin/platform-users', 'Comercialização' => '/admin/assinaturas'] as $group => $path) {
            $this->assertNotNull($document->querySelector('.fi-main-sidebar [data-group-label="'.$group.'"] a[href$="'.$path.'"]'));
        }

        $this->assertNotNull($document->querySelector('.fi-main-sidebar .fi-sidebar-group.fi-active[data-group-label="Comercialização"]'));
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
