<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['tenant_id', 'name', 'email', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasTenants
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

    /**
     * Determine whether the user can access the given Filament panel.
     *
     * The platform (master) panel is restricted to platform users; the
     * company panel is restricted to active users bound to a company.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => $this->isMaster() && $this->is_active,
            'app' => $this->tenant_id !== null && $this->is_active,
            default => false,
        };
    }

    /**
     * The companies the user may open in the company panel.
     *
     * A user only ever belongs to a single company: the one linked to their
     * account. Platform (master) users are not bound to any company and only
     * operate through the platform panel.
     *
     * @return Collection<int, Tenant>
     */
    public function getTenants(Panel $panel): Collection
    {
        if ($this->isMaster() || ! $this->is_active) {
            return collect();
        }

        $tenant = $this->tenant;

        if ($tenant === null || ! $tenant->isActive()) {
            return collect();
        }

        return collect([$tenant]);
    }

    /**
     * A user only ever accesses their own company, and only while it is active.
     *
     * This is enforced by Filament's tenant identification middleware, but the
     * same rule also protects the project's own tenancy layer.
     */
    public function canAccessTenant(Model $tenant): bool
    {
        if ($this->isMaster() || ! $this->is_active) {
            return false;
        }

        return (int) $tenant->getKey() === (int) $this->tenant_id && $tenant->isActive();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'appointment_email_opt_in' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsToMany<Branch, $this>
     */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->withTimestamps();
    }

    /**
     * Platform (master) users are not bound to any tenant.
     */
    public function isMaster(): bool
    {
        return $this->tenant_id === null && $this->hasRole(Role::Master->value);
    }
}
