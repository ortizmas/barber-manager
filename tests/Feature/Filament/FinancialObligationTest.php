<?php

namespace Tests\Feature\Filament;

use App\Actions\FinancialEntries\VoidFinancialEntry;
use App\Actions\FinancialObligations\RecordFinancialObligation;
use App\Actions\FinancialObligations\ResolveFinancialObligation;
use App\Enums\Role;
use App\Filament\Company\Resources\FinancialObligations\Pages\CreateFinancialObligation;
use App\Filament\Company\Resources\FinancialObligations\Pages\ListFinancialObligations;
use App\Models\Branch;
use App\Models\FinancialCategory;
use App\Models\FinancialObligation;
use App\Models\PaymentMethod;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FinancialObligationTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create(['currency' => 'BRL', 'timezone' => 'America/Manaus']);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 14:00:00 UTC'));
    }

    public function test_creates_an_overdue_account_and_settles_it_from_the_panel(): void
    {
        $actor = $this->signIn($this->tenant);
        [$data, $payment] = $this->catalogue($this->tenant);
        $page = $this->get($this->url('/criar'))->assertOk();
        $type = $this->updatePage($page, CreateFinancialObligation::class, ['data.type' => 'expense'])->assertOk();
        $fields = collect($data)->except('type')->mapWithKeys(fn ($value, $key) => ['data.'.$key => $value])->all();
        $this->updateSnapshot($type->json('components.0.snapshot'), $fields, 'create')->assertOk()
            ->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $account = $this->runFor($this->tenant, fn () => FinancialObligation::query()->sole());
        $this->assertDatabaseEmpty('financial_entries');
        $this->tenant->update(['currency' => 'USD']);
        $page = $this->get($this->url())->assertOk()->assertSee('Vencida');
        $modal = $this->updatePage($page, ListFinancialObligations::class, [], 'mountAction', [
            'settle', [], ['table' => true, 'recordKey' => (string) $account->id],
        ])->assertOk();
        $this->updateSnapshot($modal->json('components.0.snapshot'), [
            'mountedActions.0.data.payment_method_id' => $payment,
        ], 'callMountedAction')->assertOk();

        $entry = $this->runFor($this->tenant, fn () => $account->refresh()->financialEntry);
        $this->assertNotNull($entry);
        $this->assertSame('150.35', $entry->amount);
        $this->assertSame('BRL', $entry->currency);
        $this->assertSame($actor->id, $entry->created_by);
        $this->assertSame('expense', $entry->type->value);
        $this->get($this->url())->assertOk()->assertSee('Baixada');
    }

    public function test_settlement_preserves_original_references_and_cannot_be_repeated_or_voided_directly(): void
    {
        $this->signIn($this->tenant);
        [$data, $payment] = $this->catalogue($this->tenant, 'income');

        $this->runFor($this->tenant, function () use ($data, $payment): void {
            $account = app(RecordFinancialObligation::class)->handle($data, (string) Str::uuid());
            $account->category->update(['is_active' => false]);
            $account->branch->delete();
            $resolve = app(ResolveFinancialObligation::class);
            $details = ['payment_method_id' => $payment, 'occurred_on' => '2026-12-07'];
            $settled = $resolve->settle($account, $details);
            $this->assertInvalid(fn () => $resolve->settle($account, $details), 'data.payment_method_id');
            $this->assertInvalid(fn () => app(VoidFinancialEntry::class)->handle($settled->financialEntry, 'Tentativa'), 'reason');
            $this->assertDatabaseCount('financial_entries', 1);
            $this->assertSame('income', $settled->financialEntry->type->value);
        });
    }

    public function test_foreign_payment_and_cancellation_leave_the_ledger_intact(): void
    {
        $actor = $this->signIn($this->tenant);
        [$data, $payment] = $this->catalogue($this->tenant);
        $other = Tenant::factory()->create();
        [$foreignData, $foreignPayment] = $this->catalogue($other);
        $this->signIn($other);
        $foreign = $this->runFor($other, fn () => app(RecordFinancialObligation::class)
            ->handle(['description' => 'Conta externa'] + $foreignData, (string) Str::uuid()));
        $this->actingAs($actor);

        $this->runFor($this->tenant, function () use ($data, $payment, $foreignPayment, $actor): void {
            $action = app(RecordFinancialObligation::class);
            $key = (string) Str::uuid();
            $account = $action->handle($data, $key);
            $this->assertSame($account->id, $action->handle($data, $key)->id);
            $resolve = app(ResolveFinancialObligation::class);
            $details = ['occurred_on' => '2026-12-07'];

            $this->assertInvalid(fn () => $resolve->settle($account, ['payment_method_id' => $foreignPayment] + $details), 'data.payment_method_id');
            $this->assertTrue($account->fresh()->isOpen());
            $resolve->cancel($account, '  Conta indevida  ');
            $this->assertInvalid(fn () => $resolve->settle($account, ['payment_method_id' => $payment] + $details), 'data.payment_method_id');
            $this->assertDatabaseHas('financial_obligations', ['id' => $account->id, 'canceled_by' => $actor->id, 'cancel_reason' => 'Conta indevida']);
        });

        $this->get($this->url())->assertOk()->assertSee('Cancelada')->assertDontSee('Conta externa');
        $this->assertDatabaseEmpty('financial_entries');
        $this->expectException(AuthorizationException::class);
        $this->runFor($this->tenant, fn () => app(ResolveFinancialObligation::class)->cancel($foreign, 'Tentativa'));
    }

    public function test_failed_account_update_rolls_back_the_new_ledger_entry(): void
    {
        $this->signIn($this->tenant);
        [$data, $payment] = $this->catalogue($this->tenant);
        $this->runFor($this->tenant, function () use ($data, $payment): void {
            $account = app(RecordFinancialObligation::class)->handle($data, (string) Str::uuid());
            FinancialObligation::updating(static fn () => false);

            try {
                app(ResolveFinancialObligation::class)->settle($account, [
                    'payment_method_id' => $payment, 'occurred_on' => '2026-12-07',
                ]);
                self::fail('A baixa deveria falhar.');
            } catch (\RuntimeException $exception) {
                $this->assertSame('The financial obligation could not be updated.', $exception->getMessage());
            } finally {
                FinancialObligation::flushEventListeners();
            }

            $this->assertTrue($account->fresh()->isOpen());
            $this->assertDatabaseEmpty('financial_entries');
        });
    }

    public function test_receptionist_cannot_read_or_create_accounts(): void
    {
        $actor = User::factory()->forTenant($this->tenant)->create()->assignRole(Role::Receptionist->value);
        $this->actingAs($actor);
        $this->get($this->url())->assertForbidden();
        $this->get($this->url('/criar'))->assertForbidden();
    }

    private function assertInvalid(\Closure $write, string $field): void
    {
        try {
            $write();
            self::fail("A ação deveria rejeitar {$field}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function catalogue(Tenant $tenant, string $type = 'expense'): array
    {
        return $this->runFor($tenant, fn () => [[
            'branch_id' => Branch::factory()->for($tenant)->create(['is_active' => true])->id,
            'financial_category_id' => FinancialCategory::query()->create(['name' => 'Categoria', 'type' => $type])->id,
            'description' => 'Conta local',
            'type' => $type,
            'amount' => '150,35',
            'due_on' => '2026-12-06',
        ], PaymentMethod::query()->create(['name' => 'Pix', 'type' => 'pix'])->id]);
    }

    private function runFor(Tenant $tenant, \Closure $callback): mixed
    {
        return app(TenantContext::class)->run($tenant, $callback);
    }

    private function signIn(Tenant $tenant): User
    {
        $user = User::factory()->forTenant($tenant)->create()->assignRole(Role::Manager->value);
        $this->actingAs($user);

        return $user;
    }

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/contas-a-pagar-e-receber'.$suffix;
    }
}
