<?php

namespace Tests\Feature\Filament;

use App\Actions\Products\SaveProduct;
use App\Enums\Role;
use App\Filament\Company\Resources\Products\Pages\CreateProduct;
use App\Filament\Company\Resources\Products\Pages\EditProduct;
use App\Filament\Company\Resources\Products\Pages\ListProducts;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProductPanelTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create();
        $this->other = Tenant::factory()->create();
    }

    public function test_manager_creates_edits_and_deactivates_a_product(): void
    {
        $this->signIn(Role::Manager);
        $page = $this->get($this->url('/criar'))->assertOk();

        $this->updatePage($page, CreateProduct::class, [
            'data.name' => ' Pomada modeladora ',
            'data.sku' => ' pm-01 ',
            'data.description' => 'Fixação média.',
            'data.price' => '59,90',
            'data.tenant_id' => $this->other->id,
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $product = app(TenantContext::class)->run($this->tenant, fn () => Product::query()->sole());
        $this->assertSame('PM-01', $product->sku);
        $this->assertSame('59.90', $product->price);
        $this->assertSame('Pomada modeladora', $product->name);

        $edit = $this->get($this->url('/'.$product->id.'/editar'))->assertOk()->assertSee('PM-01');
        $this->updatePage($edit, EditProduct::class, [
            'data.price' => '0,00',
            'data.is_active' => false,
            'data.tenant_id' => $this->other->id,
        ], 'save')->assertOk();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'tenant_id' => $this->tenant->id,
            'price' => '0.00',
            'is_active' => false,
        ]);
        $this->updatePage($this->get($this->url())->assertOk(), ListProducts::class, [
            'tableFilters.is_active.value' => '1',
        ])->assertOk()->assertDontSee('PM-01');
    }

    public function test_isolates_list_search_and_edit_and_rechecks_permissions_on_livewire(): void
    {
        $local = $this->product($this->tenant, 'Pomada Local', 'CAT-01');
        $foreign = $this->product($this->other, 'Pomada Externa', 'CAT-02');
        $this->signIn(Role::Receptionist);

        $page = $this->get($this->url())->assertOk()->assertSee('Pomada Local')->assertDontSee('Pomada Externa');
        $this->updatePage($page, ListProducts::class, ['tableSearch' => 'CAT-01'])
            ->assertOk()->assertSee('Pomada Local')->assertDontSee('Pomada Externa');
        $forgedSearch = $this->updatePage($page, ListProducts::class, ['tableSearch' => 'CAT-02'])->assertOk();
        $this->assertStringNotContainsString('Pomada Externa', $forgedSearch->json('components.0.effects.html'));

        $this->get($this->url('/criar'))->assertForbidden();
        $this->get($this->url('/'.$local->id.'/editar'))->assertForbidden();

        $manager = $this->signIn(Role::Manager);
        $this->get($this->url('/'.$foreign->id.'/editar'))->assertNotFound();
        $this->get('/painel/'.$this->other->slug.'/produtos')->assertNotFound();
        $edit = $this->get($this->url('/'.$local->id.'/editar'))->assertOk();
        $manager->syncRoles([Role::Barber->value]);
        $this->updatePage($edit, EditProduct::class, ['data.name' => 'Alterado'], 'save')->assertForbidden();
        $this->updatePage($page, ListProducts::class, ['tableSearch' => 'CAT'])->assertForbidden();
        $this->get($this->url())->assertForbidden();
        $this->assertDatabaseHas('products', ['id' => $local->id, 'name' => 'Pomada Local']);
    }

    public function test_validates_price_and_sku_and_keeps_inactive_skus_reserved_per_tenant(): void
    {
        $this->signIn(Role::Manager);
        $this->product($this->other, 'Produto externo', 'PM-01');
        $page = $this->get($this->url('/criar'))->assertOk();

        $result = $this->updatePage($page, CreateProduct::class, [
            'data.name' => 'Pomada',
            'data.sku' => 'SKU errado',
            'data.price' => '10,123',
        ], 'create')->assertOk();
        $errors = json_decode($result->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.sku', $errors);
        $this->assertArrayHasKey('data.price', $errors);

        app(TenantContext::class)->run($this->tenant, function (): void {
            $save = app(SaveProduct::class);
            $data = ['name' => 'Pomada', 'sku' => 'PM-01', 'price' => '9999999999,99', 'is_active' => false];
            $product = $save->handle($data);
            $this->assertSame('9999999999.99', $product->price);

            foreach ([-1, '-0,01', '10000000000.00', '1e2'] as $price) {
                $this->assertInvalid(fn () => $save->handle(['price' => $price] + $data, $product), 'data.price');
            }

            $this->assertInvalid(fn () => $save->handle(['sku' => ' pm-01 '] + $data), 'data.sku');

            foreach (['price' => '-1.00', 'sku' => 'pm-01'] as $field => $value) {
                try {
                    DB::transaction(fn () => DB::table('products')->where('id', $product->id)->update([$field => $value]));
                    self::fail('O PostgreSQL aceitou um produto inválido.');
                } catch (QueryException $exception) {
                    $this->assertSame('23514', $exception->getCode());
                }
            }
        });

        $this->assertDatabaseCount('products', 2);
    }

    public function test_action_rejects_missing_context_and_foreign_records(): void
    {
        $this->signIn(Role::Manager);
        $foreign = $this->product($this->other, 'Externo', 'PM-01');
        $data = ['name' => 'Alterado', 'sku' => 'PM-01', 'price' => '7.00', 'is_active' => true];
        $save = app(SaveProduct::class);

        try {
            $save->handle($data);
            self::fail('O cadastro deveria exigir o contexto da empresa.');
        } catch (AuthorizationException $exception) {
            $this->assertDatabaseCount('products', 1);
        }

        $this->expectException(AuthorizationException::class);
        app(TenantContext::class)->run($this->tenant, fn () => $save->handle($data, $foreign));
    }

    private function assertInvalid(\Closure $call, string $field): void
    {
        try {
            $call();
            self::fail('O campo deveria ser rejeitado.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function signIn(Role $role): User
    {
        $user = User::factory()->forTenant($this->tenant)->create()->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    private function product(Tenant $tenant, string $name, string $sku): Product
    {
        return app(TenantContext::class)->run($tenant, fn () => Product::query()->create([
            'name' => $name, 'sku' => $sku, 'price' => '9.00',
        ]));
    }

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/produtos'.$suffix;
    }
}
