<?php

namespace App\Filament\Company\Livewire;

use App\Enums\Permission;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Filament\Notifications\Livewire\DatabaseNotifications;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;

class AppointmentNotifications extends DatabaseNotifications
{
    public function getNotificationsQuery(): Builder|Relation
    {
        $query = parent::getNotificationsQuery();
        $user = $this->getUser();
        $tenant = app(TenantContext::class)->get();

        if (! $user instanceof User || $tenant === null || ! $user->canAccessTenant($tenant)
            || ! Gate::forUser($user)->allows(Permission::AppointmentsView->value)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('data->tenant_id', (string) $tenant->id);
    }
}
