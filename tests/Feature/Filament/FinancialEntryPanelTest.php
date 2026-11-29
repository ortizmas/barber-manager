<?php

namespace Tests\Feature\Filament;

use App\Actions\FinancialCategories\SaveFinancialCategory;
use App\Actions\FinancialEntries\RecordFinancialEntry;
use App\Actions\FinancialEntries\VoidFinancialEntry;
use App\Enums\Role;
use App\Filament\Company\Resources\FinancialEntries\Pages\CreateFinancialEntry;
use App\Filament\Company\Resources\FinancialEntries\Pages\ListFinancialEntries;
use App\Models\Branch;
use App\Models\FinancialCategory;
use App\Models\FinancialEntry;
use App\Models\PaymentMethod;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FinancialEntryPanelTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create(['currency' => 'BRL', 'timezone' => 'America/Manaus']);
        $this->other = Tenant::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 14:00:00 UTC'));
    }

    public function test_records_and_voids_a_financial_entry_from_the_panel(): void
    {
        $actor = $this->signIn();
        $data = $this->data($this->tenant);
        $page = $this->get($this->url('/criar'))->assertOk();
        $type = $this->updatePage($page, CreateFinancialEntry::class, ['data.type' => 'income'])->assertOk();
        $fields = collect($data)->except('type')->mapWithKeys(fn ($value, $key) => ['data.'.$key => $value])->all();

        $this->updateSnapshot($type->json('components.0.snapshot'), $fields + ['data.tenant_id' => $this->other->id], 'create')
            ->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $entry = $this->inTenant(fn () => FinancialEntry::query()->sole());
        $this->assertSame('95.30', $entry->amount);
        $this->assertSame('BRL', $entry->currency);
        $this->assertSame($actor->id, $entry->created_by);
        $this->assertSame($this->tenant->id, $entry->tenant_id);

        $page = $this->get($this->url())->assertOk()->assertSee('Receita local');
        $modal = $this->updatePage($page, ListFinancialEntries::class, [], 'mountAction', ['void', [], ['table' => true, 'recordKey' => (string) $entry->id]])
            ->assertOk();
        $this->updateSnapshot($modal->json('components.0.snapshot'), ['mountedActions.0.data.reason' => 'Duplicado no comprovante'], 'callMountedAction')
            ->assertOk();
        $this->assertDatabaseHas('financial_entries', [
            'id' => $entry->id,
            'amount' => '95.30',
            'voided_by' => $actor->id,
            'voided_at' => '2026-12-07 14:00:00',
            'void_reason' => 'Duplicado no comprovante',
        ]);
    }

    public function test_reuses_a_request_id_without_creating_duplicate_entries(): void
    {
        $this->signIn();
        $data = $this->data($this->tenant);
        $key = (string) Str::uuid();

        $this->inTenant(function () use ($data, $key): void {
            $action = app(RecordFinancialEntry::class);
            $first = $action->handle($data, $key);
            $repeat = $action->handle(['amount' => '95.30'] + $data, $key);
            $this->assertSame($first->id, $repeat->id);
            $this->assertInvalid(fn () => $action->handle(['amount' => '96.00'] + $data, $key), 'data.description');
            $this->assertSame(1, FinancialEntry::query()->count());
        });
    }

    public function test_rejects_invalid_amounts_types_and_foreign_references(): void
    {
        $this->signIn();
        $data = $this->data($this->tenant);
        $foreign = $this->data($this->other);
        $this->inTenant(function () use ($data, $foreign): void {
            $action = app(RecordFinancialEntry::class);

            foreach (['branch_id', 'financial_category_id', 'payment_method_id'] as $key) {
                $this->assertInvalid(fn () => $action->handle([$key => $foreign[$key]] + $data, (string) Str::uuid()), 'data.'.$key);
            }
            $this->assertInvalid(fn () => $action->handle(['type' => 'expense'] + $data, (string) Str::uuid()), 'data.financial_category_id');
            $this->assertInvalid(fn () => $action->handle(['amount' => '0,00'] + $data, (string) Str::uuid()), 'data.amount');
            $this->assertInvalid(fn () => $action->handle(['amount' => '12,345'] + $data, (string) Str::uuid()), 'data.amount');
            $this->assertInvalid(fn () => $action->handle(['occurred_on' => '2026-12-08'] + $data, (string) Str::uuid()), 'data.occurred_on');
        });

        $this->assertDatabaseEmpty('financial_entries');
    }

    public function test_listing_and_cancellation_respect_financial_permissions_and_tenant_scope(): void
    {
        $local = $this->data($this->tenant);
        $foreign = ['description' => 'Registro externo'] + $this->data($this->other);
        $this->signIn($this->other);
        $foreignEntry = app(TenantContext::class)->run($this->other, fn () => app(RecordFinancialEntry::class)->handle($foreign, (string) Str::uuid()));
        $this->signIn();
        $entry = $this->inTenant(fn () => app(RecordFinancialEntry::class)->handle($local, (string) Str::uuid()));

        $page = $this->get($this->url())->assertOk()->assertSee('Receita local')->assertDontSee('Registro externo');
        $this->updatePage($page, ListFinancialEntries::class, ['tableSearch' => 'externo'])
            ->assertOk()->assertDontSee('Registro externo');

        try {
            $this->inTenant(fn () => app(VoidFinancialEntry::class)->handle($foreignEntry, 'Motivo'));
            self::fail('O cancelamento atravessou o limite da empresa.');
        } catch (AuthorizationException) {
            $this->assertNull($foreignEntry->voided_at);
        }

        $this->signIn(role: Role::Receptionist);
        $this->get($this->url())->assertForbidden();
        $this->expectException(AuthorizationException::class);
        $this->inTenant(fn () => app(VoidFinancialEntry::class)->handle($entry, 'Motivo'));
    }

    public function test_database_protects_category_type_and_void_history(): void
    {
        $this->signIn();
        $data = $this->data($this->tenant);
        $this->inTenant(function () use ($data): void {
            $entry = app(RecordFinancialEntry::class)->handle($data, (string) Str::uuid());
            $category = FinancialCategory::query()->findOrFail($entry->financial_category_id);
            $this->assertInvalid(fn () => app(SaveFinancialCategory::class)->handle([
                'name' => $category->name, 'type' => 'expense', 'is_active' => true,
            ], $category), 'data.type');

            try {
                DB::transaction(fn () => DB::table('financial_entries')->where('id', $entry->id)->update(['type' => 'expense']));
                self::fail('O PostgreSQL aceitou um tipo incompatível.');
            } catch (QueryException $exception) {
                $this->assertSame('23503', $exception->getCode());
            }

            $void = app(VoidFinancialEntry::class);
            $this->assertInvalid(fn () => $void->handle($entry, '  '), 'reason');
            $void->handle($entry, 'Correção');
            $this->assertInvalid(fn () => $void->handle($entry, 'Outro motivo'), 'reason');
            $this->assertDatabaseHas('financial_entries', ['id' => $entry->id, 'void_reason' => 'Correção']);
        });
    }

    private function assertInvalid(\Closure $call, string $field): void
    {
        try {
            $call();
            self::fail("A operação deveria rejeitar {$field}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function data(Tenant $tenant): array
    {
        return app(TenantContext::class)->run($tenant, fn () => [
            'branch_id' => Branch::factory()->for($tenant)->create(['is_active' => true])->id,
            'financial_category_id' => FinancialCategory::query()->create(['name' => 'Vendas', 'type' => 'income'])->id,
            'payment_method_id' => PaymentMethod::query()->create(['name' => 'Pix', 'type' => 'pix'])->id,
            'type' => 'income',
            'description' => 'Receita local',
            'amount' => '95,30',
            'occurred_on' => '2026-12-07',
        ]);
    }

    private function signIn(?Tenant $tenant = null, Role $role = Role::Manager): User
    {
        $user = User::factory()->forTenant($tenant ?? $this->tenant)->create()->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    private function inTenant(\Closure $callback): mixed
    {
        return app(TenantContext::class)->run($this->tenant, $callback);
    }

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/receitas-e-despesas'.$suffix;
    }
}
