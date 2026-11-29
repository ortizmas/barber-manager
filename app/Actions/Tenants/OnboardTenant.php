<?php

namespace App\Actions\Tenants;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\TenantOwnerInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Onboards a company: registers it, creates the main branch and the owner
 * user (role `owner`), then sends the invitation e-mail so the owner can set
 * their own password.
 *
 * The invitation is dispatched only after the transaction commits, so no
 * e-mail is sent for a company that failed to be persisted.
 */
class OnboardTenant
{
    public function __construct(private readonly CreateTenant $createTenant) {}

    /**
     * @param  array<string, mixed>  $tenantData
     * @param  array{name?: string, email?: string}  $owner
     */
    public function handle(array $tenantData, array $owner, ?string $branchName = null): Tenant
    {
        [$tenant, $ownerUser] = DB::transaction(function () use ($tenantData, $owner, $branchName): array {
            $tenant = $this->createTenant->handle($tenantData);

            $this->createMainBranch($tenant, $branchName);

            $ownerUser = $this->createOwner($tenant, $owner);

            return [$tenant, $ownerUser];
        });

        $this->sendInvitation($ownerUser);

        return $tenant;
    }

    protected function createMainBranch(Tenant $tenant, ?string $branchName): Branch
    {
        $name = trim((string) $branchName);

        return Branch::create([
            'tenant_id' => $tenant->id,
            'name' => $name === '' ? $tenant->name : $name,
            'email' => $tenant->email,
            'phone' => $tenant->phone,
            'country' => 'BR',
            'timezone' => $tenant->timezone,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array{name?: string, email?: string}  $owner
     */
    protected function createOwner(Tenant $tenant, array $owner): User
    {
        $name = trim((string) ($owner['name'] ?? ''));
        $email = Str::lower(trim((string) ($owner['email'] ?? '')));

        if ($name === '' || $email === '') {
            throw new InvalidArgumentException('Nome e e-mail do proprietário são obrigatórios.');
        }

        $user = User::create([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'email' => $email,
            'password' => Str::password(32),
            'is_active' => true,
        ]);

        $user->assignRole(Role::Owner->value);

        return $user;
    }

    protected function sendInvitation(User $owner): void
    {
        $token = Password::broker()->createToken($owner);

        $owner->notify(new TenantOwnerInvitation($token));
    }
}
