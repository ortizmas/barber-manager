<?php

namespace Tests\Feature\Filament;

use App\Actions\Subscriptions\CreateSubscription;
use App\Actions\Users\SaveCompanyUser;
use App\Enums\Role;
use App\Filament\Company\Resources\Users\Pages\CreateUser;
use App\Filament\Company\Resources\Users\Pages\EditUser;
use App\Filament\Company\Resources\Users\Pages\ListUsers;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\TenantOwnerInvitation;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CompanyUserPanelTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Notification::fake();
        $this->tenant = Tenant::factory()->create();
        $this->other = Tenant::factory()->create();
    }

    public function test_list_and_search_show_only_users_of_the_current_company(): void
    {
        $this->signIn(Role::Owner, 'Dono Local');
        $this->user($this->tenant, Role::Barber, 'Barbeiro Local');
        $this->user($this->other, Role::Barber, 'Barbeiro Externo');

        $page = $this->get($this->url())->assertOk()
            ->assertSee('Barbeiro Local')->assertSee('Dono Local')->assertDontSee('Barbeiro Externo');

        $this->updatePage($page, ListUsers::class, ['tableSearch' => 'Barbeiro'])
            ->assertOk()->assertSee('Barbeiro Local')->assertDontSee('Barbeiro Externo');

        $this->assertFalse(app(TenantContext::class)->has());
    }

    public function test_only_users_with_the_manage_permission_reach_the_menu(): void
    {
        foreach ([Role::Receptionist, Role::Barber] as $role) {
            $this->signIn($role);
            $this->get($this->url())->assertForbidden();
            $this->get($this->url('/criar'))->assertForbidden();
        }

        $this->signIn(Role::Manager);
        $this->get($this->url())->assertOk();
        $this->get($this->url('/criar'))->assertOk();
    }

    public function test_manager_invites_a_user_bound_to_the_current_company(): void
    {
        $this->signIn(Role::Manager);
        $branch = $this->branch($this->tenant, 'Centro');
        $page = $this->get($this->url('/criar'))->assertOk();

        $this->updatePage($page, CreateUser::class, [
            'data.name' => '  Nova Recepcionista ',
            'data.email' => 'Nova@Example.com',
            'data.roles' => [Role::Receptionist->value],
            'data.branch_ids' => [$branch->id],
            'data.tenant_id' => $this->other->id,
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $user = User::query()->where('email', 'nova@example.com')->sole();
        $this->assertSame($this->tenant->id, $user->tenant_id);
        $this->assertSame('Nova Recepcionista', $user->name);
        $this->assertTrue($user->is_active);
        $this->assertNull($user->email_verified_at);
        $this->assertSame([Role::Receptionist->value], $user->getRoleNames()->all());
        $this->assertSame([$branch->id], $this->inContext(fn () => $user->branches()->pluck('branches.id')->all()));
        Notification::assertSentTo($user, TenantOwnerInvitation::class);
    }

    public function test_manager_cannot_grant_or_change_more_access_than_they_have(): void
    {
        $manager = $this->signIn(Role::Manager);
        $owner = $this->user($this->tenant, Role::Owner, 'Dono');
        $page = $this->get($this->url('/criar'))->assertOk();

        $errors = $this->errors($this->updatePage($page, CreateUser::class, [
            'data.name' => 'Intruso',
            'data.email' => 'intruso@example.com',
            'data.roles' => [Role::Owner->value],
        ], 'create'));
        $this->assertArrayHasKey('data.roles.0', $errors);

        $errors = $this->errors($this->updatePage($page, CreateUser::class, [
            'data.name' => 'Intruso',
            'data.email' => 'intruso@example.com',
            'data.roles' => [Role::Master->value],
        ], 'create'));
        $this->assertArrayHasKey('data.roles.0', $errors);
        $this->assertDatabaseMissing('users', ['email' => 'intruso@example.com']);

        $this->get($this->url('/'.$owner->id.'/editar'))->assertForbidden();
        $this->get($this->url('/'.$manager->id.'/editar'))->assertForbidden();

        $this->expectException(AuthorizationException::class);
        $this->inContext(fn () => app(SaveCompanyUser::class)->handle([
            'name' => 'Dono', 'email' => $owner->email, 'is_active' => false, 'roles' => [Role::Owner->value],
        ], $owner));
    }

    public function test_owner_manages_other_owners_but_never_their_own_account(): void
    {
        $owner = $this->signIn(Role::Owner);
        $partner = $this->user($this->tenant, Role::Owner, 'Sócio');

        $this->get($this->url('/'.$owner->id.'/editar'))->assertForbidden();

        $page = $this->get($this->url('/'.$partner->id.'/editar'))->assertOk()->assertSee('Proprietário');
        $this->updatePage($page, EditUser::class, [
            'data.roles' => [Role::Manager->value],
            'data.is_active' => false,
        ], 'save')->assertOk();

        $partner->refresh();
        $this->assertFalse($partner->is_active);
        $this->assertSame([Role::Manager->value], $partner->getRoleNames()->all());
        $this->assertFalse($partner->canAccessPanel(filament()->getPanel('app')));
    }

    public function test_foreign_users_and_branches_are_unreachable(): void
    {
        $this->signIn(Role::Owner);
        $foreign = $this->user($this->other, Role::Barber, 'Externo');
        $local = $this->user($this->tenant, Role::Barber, 'Local');
        $foreignBranch = $this->branch($this->other, 'Filial externa');

        $this->get($this->url('/'.$foreign->id.'/editar'))->assertNotFound();
        $this->get('/painel/'.$this->other->slug.'/usuarios')->assertNotFound();

        $page = $this->get($this->url('/'.$local->id.'/editar'))->assertOk();
        foreach ([$foreignBranch->id, $foreignBranch->id + 100] as $invalid) {
            $errors = $this->errors($this->updatePage($page, EditUser::class, [
                'data.name' => 'Alterado',
                'data.branch_ids' => [$invalid],
            ], 'save'));
            $this->assertNotEmpty(array_filter(array_keys($errors), fn (string $key): bool => str_starts_with($key, 'data.branch_ids')));
        }
        $this->assertDatabaseHas('users', ['id' => $local->id, 'name' => 'Local']);
        $this->assertDatabaseEmpty('branch_user');

        $this->expectException(AuthorizationException::class);
        $this->inContext(fn () => app(SaveCompanyUser::class)->handle([
            'name' => 'Externo', 'email' => $foreign->email, 'is_active' => false, 'roles' => [Role::Barber->value],
        ], $foreign));
    }

    public function test_email_can_change_only_while_the_invitation_is_pending(): void
    {
        $this->signIn(Role::Owner);
        $pending = $this->user($this->tenant, Role::Barber, 'Pendente', verified: false);
        $accepted = $this->user($this->tenant, Role::Barber, 'Aceito');

        $page = $this->get($this->url('/'.$pending->id.'/editar'))->assertOk();
        $this->updatePage($page, EditUser::class, ['data.email' => 'corrigido@example.com'], 'save')->assertOk();
        $this->assertSame('corrigido@example.com', $pending->refresh()->email);

        $original = $accepted->email;
        try {
            $this->inContext(fn () => app(SaveCompanyUser::class)->handle([
                'name' => 'Aceito', 'email' => 'tomado@example.com', 'is_active' => true, 'roles' => [Role::Barber->value],
            ], $accepted));
            self::fail('A alteração de e-mail deveria ter sido recusada.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('data.email', $exception->errors());
        }
        $this->assertSame($original, $accepted->refresh()->email);

        $page = $this->get($this->url('/'.$accepted->id.'/editar'))->assertOk();
        $this->updatePage($page, EditUser::class, ['data.name' => 'Aceito Editado'], 'save')->assertOk();
        $this->assertDatabaseHas('users', ['id' => $accepted->id, 'name' => 'Aceito Editado', 'email' => $original]);
    }

    public function test_pending_invitation_can_be_resent_and_accepted_by_any_company_role(): void
    {
        $this->signIn(Role::Manager);
        $barber = $this->user($this->tenant, Role::Barber, 'Barbeiro', verified: false);

        $page = $this->get($this->url())->assertOk()->assertSee('Pendente');
        $mounted = $this->updatePage($page, ListUsers::class, [], 'mountAction', [
            'resendInvitation', [], ['table' => true, 'recordKey' => (string) $barber->id],
        ])->assertOk();
        $this->updateSnapshot($mounted->json('components.0.snapshot'), [], 'callMountedAction')->assertOk();

        $token = null;
        Notification::assertSentTo($barber, TenantOwnerInvitation::class, function (TenantOwnerInvitation $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

        $mail = (new TenantOwnerInvitation($token))->toMail($barber);
        $this->post($mail->actionUrl, [
            'name' => 'Barbeiro',
            'password' => 'nova-senha-123',
            'password_confirmation' => 'nova-senha-123',
        ])->assertRedirect(route('home'));
        $this->assertNotNull($barber->refresh()->email_verified_at);
    }

    public function test_plan_limit_blocks_new_users(): void
    {
        $plan = Plan::query()->create([
            'name' => 'Plano base', 'code' => 'controle', 'billing_interval' => 'monthly', 'price' => '50.00', 'max_users' => 1,
        ]);
        $this->actingAs(User::factory()->create(['tenant_id' => null])->assignRole(Role::Master->value));
        app(CreateSubscription::class)->handle(['tenant_id' => $this->tenant->id, 'plan_id' => $plan->id], (string) Str::uuid());
        $this->signIn(Role::Owner);

        $errors = $this->errors($this->updatePage($this->get($this->url('/criar'))->assertOk(), CreateUser::class, [
            'data.name' => 'Excedente',
            'data.email' => 'excedente@example.com',
            'data.roles' => [Role::Barber->value],
        ], 'create'));

        $this->assertArrayHasKey('data.email', $errors);
        $this->assertDatabaseMissing('users', ['email' => 'excedente@example.com']);
        Notification::assertNothingSent();
    }

    private function signIn(Role $role, ?string $name = null): User
    {
        $user = $this->user($this->tenant, $role, $name ?? 'Usuário '.$role->value);
        $this->actingAs($user);

        return $user;
    }

    private function user(Tenant $tenant, Role $role, string $name, bool $verified = true): User
    {
        $factory = User::factory()->forTenant($tenant);

        return ($verified ? $factory : $factory->unverified())
            ->create(['name' => $name])
            ->assignRole($role->value);
    }

    private function branch(Tenant $tenant, string $name): Branch
    {
        return Branch::factory()->create(['tenant_id' => $tenant->id, 'name' => $name]);
    }

    private function inContext(\Closure $callback): mixed
    {
        return app(TenantContext::class)->run($this->tenant, $callback);
    }

    /**
     * @return array<string, mixed>
     */
    private function errors(TestResponse $response): array
    {
        $response->assertOk();

        return json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'] ?? [];
    }

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/usuarios'.$suffix;
    }
}
