<?php

namespace App\Actions\Professionals;

use App\Models\Professional;
use App\Models\Service;
use App\Support\ContactDetails;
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

        if (! array_key_exists('service_ids', $data)) {
            $professional ??= new Professional;
            $professional->fill($attributes)->save();

            return $professional;
        }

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

        return DB::transaction(function () use ($professional, $attributes, $serviceIds): Professional {
            $professional = $professional === null
                ? new Professional
                : Professional::query()->lockForUpdate()->findOrFail($professional->getKey());

            $professional->fill($attributes)->save();
            $professional->services()->syncWithPivotValues($serviceIds, ['tenant_id' => $professional->tenant_id]);

            return $professional;
        });
    }
}
