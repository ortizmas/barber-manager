<?php

namespace App\Actions\Commissions;

use App\Models\Commission;
use App\Models\Professional;
use App\Support\FinancialAmount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ConfigureCommissionRate
{
    public function handle(array $data): Professional
    {
        Gate::authorize('configure', Commission::class);
        $values = Validator::make(['data' => [
            'professional_id' => $data['professional_id'] ?? null,
            'rate' => FinancialAmount::normalize($data['rate'] ?? null),
        ]], [
            'data.professional_id' => ['required', 'integer', 'min:1'],
            'data.rate' => [...FinancialAmount::NON_NEGATIVE_RULES, 'max:100'],
        ], [], [
            'data.professional_id' => 'profissional',
            'data.rate' => 'percentual',
        ])->validate()['data'];

        return DB::transaction(function () use ($values): Professional {
            $professional = Professional::query()->lockForUpdate()->find($values['professional_id']);

            if ($professional === null) {
                throw ValidationException::withMessages(['data.professional_id' => 'Selecione um profissional desta empresa.']);
            }

            $rate = FinancialAmount::decimal($values['rate']);
            $previous = $professional->commission_rate;

            if ($rate === $previous) {
                return $professional;
            }

            $professional->forceFill(['commission_rate' => $rate]);
            if (! $professional->save()) {
                throw new RuntimeException('The commission rate could not be saved.');
            }

            DB::table('commission_rate_changes')->insert([
                'tenant_id' => $professional->tenant_id,
                'professional_id' => $professional->id,
                'actor_id' => Auth::id(),
                'previous_rate' => $previous,
                'new_rate' => $rate,
                'occurred_at' => CarbonImmutable::now('UTC'),
            ]);

            return $professional;
        });
    }
}
