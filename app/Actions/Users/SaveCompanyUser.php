<?php

namespace App\Actions\Users;

use App\Enums\PlanLimit;
use App\Enums\Role;
use App\Models\Branch;
use App\Models\User;
use App\Services\Subscriptions\PlanAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a user of the current company, from the company panel.
 *
 * The company always comes from the tenant context, never from the payload.
 * Roles are limited to the ones the acting user may assign and branches to the
 * ones of the current company. A new user receives an invitation e-mail to set
 * their own password; nobody types a password for someone else.
 */
class SaveCompanyUser
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?User $user = null): User
    {
        Gate::authorize($user === null ? 'create' : 'update', $user ?? User::class);

        $tenant = app(TenantContext::class)->get();
        $actor = Auth::user();

        if ($tenant === null || ! $actor instanceof User || ($user !== null && (int) $user->tenant_id !== (int) $tenant->id)) {
            throw new AuthorizationException;
        }

        $attributes = $this->validate($data, $actor, $user);
        $branchIds = $this->validateBranches($attributes['branch_ids'] ?? []);

        $save = function () use ($tenant, $user, $attributes, $branchIds): User {
            if ($user === null) {
                $record = new User;
                $record->forceFill(['tenant_id' => $tenant->id, 'password' => Str::password(32)]);
            } else {
                $record = User::query()->lockForUpdate()->findOrFail($user->getKey());
                Gate::authorize('update', $record);
            }

            $record->fill([
                'name' => $attributes['name'],
                'email' => $attributes['email'],
                'is_active' => $attributes['is_active'],
            ])->save();

            $record->syncRoles($attributes['roles']);
            $record->branches()->sync($branchIds);

            return $record;
        };

        if ($user !== null) {
            return DB::transaction($save);
        }

        $created = app(PlanAccess::class)->createWithinLimit($tenant, PlanLimit::Users, 'data.email', $save);

        app(SendUserInvitation::class)->handle($created);

        return $created;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, email: string, is_active: bool, roles: array<int, string>, branch_ids?: array<int, int>}
     */
    private function validate(array $data, User $actor, ?User $user): array
    {
        if (is_string($data['email'] ?? null)) {
            $data['email'] = Str::lower(trim($data['email']));
        }

        if (is_string($data['name'] ?? null)) {
            $data['name'] = trim($data['name']);
        }

        $assignable = array_map(fn (Role $role): string => $role->value, Role::assignableBy($actor));

        $attributes = Validator::make(['data' => $data], [
            'data.name' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
            'data.email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->getKey())],
            'data.is_active' => ['required', 'boolean'],
            'data.roles' => ['required', 'array', 'list', 'min:1'],
            'data.roles.*' => ['required', 'string', 'distinct', Rule::in($assignable)],
            'data.branch_ids' => ['nullable', 'array', 'list'],
            'data.branch_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ], [
            'data.email.unique' => 'Este e-mail já está em uso.',
            'data.roles.*.in' => 'Selecione apenas perfis que você pode atribuir.',
        ], [
            'data.name' => 'nome',
            'data.email' => 'e-mail',
            'data.is_active' => 'situação',
            'data.roles' => 'perfis',
            'data.roles.*' => 'perfil',
            'data.branch_ids' => 'unidades',
            'data.branch_ids.*' => 'unidade',
        ])->validate()['data'];

        // Once the user has accepted the invitation the e-mail is their login:
        // changing it would let someone else take over the account through a
        // password reset.
        if ($user !== null && $user->email_verified_at !== null && $attributes['email'] !== $user->email) {
            throw ValidationException::withMessages([
                'data.email' => 'O e-mail só pode ser alterado enquanto o convite estiver pendente.',
            ]);
        }

        return $attributes;
    }

    /**
     * @param  array<int, int>  $branchIds
     * @return array<int, int>
     */
    private function validateBranches(array $branchIds): array
    {
        if ($branchIds !== [] && Branch::query()->whereKey($branchIds)->count() !== count($branchIds)) {
            throw ValidationException::withMessages([
                'data.branch_ids' => 'Selecione apenas unidades desta empresa.',
            ]);
        }

        return $branchIds;
    }
}
