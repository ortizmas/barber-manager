<?php

namespace App\Actions\Professionals;

use App\Enums\PlanLimit;
use App\Models\Professional;
use App\Models\Service;
use App\Services\Subscriptions\PlanAccess;
use App\Support\ContactDetails;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveProfessional
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?Professional $professional = null): Professional
    {
        Gate::authorize($professional === null ? 'create' : 'update', $professional ?? Professional::class);

        $attributes = ContactDetails::validate($data);

        $serviceIds = array_key_exists('service_ids', $data) ? $this->validateServices($data) : null;
        $save = function () use ($professional, $attributes, $serviceIds): Professional {
            $professional = $professional === null
                ? new Professional
                : Professional::query()->lockForUpdate()->findOrFail($professional->getKey());

            $professional->fill($attributes)->save();
            if ($serviceIds !== null) {
                $professional->services()->syncWithPivotValues($serviceIds, ['tenant_id' => $professional->tenant_id]);
            }

            return $professional;
        };

        return $professional === null
            ? app(PlanAccess::class)->createWithinLimit(app(TenantContext::class)->get(), PlanLimit::Professionals, 'data.name', $save)
            : DB::transaction($save);
    }

    private function validateServices(array $data): array
    {
        Gate::authorize('viewAny', Service::class);

        $serviceIds = Validator::make(['data' => $data], [
            'data.service_ids' => ['present', 'array', 'list'],
            'data.service_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ], [], [
            'data.service_ids' => 'serviços',
            'data.service_ids.*' => 'serviço',
        ])->validate()['data']['service_ids'];

        if (Service::query()->whereKey($serviceIds)->count() !== count($serviceIds)) {
            throw ValidationException::withMessages([
                'data.service_ids' => 'Selecione apenas serviços cadastrados nesta empresa.',
            ]);
        }

        return $serviceIds;
    }
}
