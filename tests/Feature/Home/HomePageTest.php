<?php

namespace Tests\Feature\Home;

use App\Enums\PlanFeature;
use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_lists_only_active_plans(): void
    {
        $this->plan('basico', 'Plano Básico', '79.90', true, [
            'description' => 'Para quem está começando.',
            'max_branches' => 1,
            'disabled_features' => [PlanFeature::Inventory->value],
        ]);
        $this->plan('pro', 'Plano Pro', '149.00', true, ['billing_interval' => 'annual']);
        $this->plan('antigo', 'Plano Descontinuado', '39.00', false);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Plano Básico')
            ->assertSee('Para quem está começando.')
            ->assertSee('79,90')
            ->assertSee('Plano Pro')
            ->assertSee('/ anual')
            ->assertSee('Não inclui: ', false)
            ->assertDontSee('Plano Descontinuado')
            ->assertSeeInOrder(['Plano Básico', 'Plano Pro']);
    }

    public function test_home_shows_empty_state_without_active_plans(): void
    {
        $this->plan('antigo', 'Plano Descontinuado', '39.00', false);

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('Plano Descontinuado')
            ->assertSee('Os planos ainda não estão disponíveis.');
    }

    public function test_home_uses_configured_name_and_links_to_login(): void
    {
        config(['app.name' => 'Navalha Pro']);

        $this->get('/')
            ->assertOk()
            ->assertSee('<html lang="pt-BR">', false)
            ->assertSee('Navalha Pro')
            ->assertSee(route('filament.app.auth.login'), false)
            ->assertDontSee('Laravel')
            ->assertDontSee('laravel.com');
    }

    public function test_home_does_not_expose_company_data(): void
    {
        $tenant = Tenant::factory()->create(['name' => 'Barbearia Secreta do Teste']);

        $this->get('/')
            ->assertOk()
            ->assertDontSee($tenant->name)
            ->assertDontSee($tenant->slug);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function plan(string $code, string $name, string $price, bool $active, array $attributes = []): Plan
    {
        return Plan::query()->create($attributes + [
            'code' => $code,
            'name' => $name,
            'price' => $price,
            'is_active' => $active,
            'billing_interval' => 'monthly',
        ]);
    }
}
