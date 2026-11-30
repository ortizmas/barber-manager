<?php

namespace App\Actions\Loyalty;

use App\Models\Customer;
use App\Models\LoyaltyMovement;
use App\Models\LoyaltyProgram;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RedeemLoyaltyReward
{
    public function handle(int $customerId, array $data): LoyaltyMovement
    {
        Gate::authorize('manage', LoyaltyProgram::class);

        $details = Validator::make(['data' => $data], [
            'data.request_id' => ['required', 'uuid'],
            'data.reward_points' => ['required', 'integer', 'between:1,'.SaveLoyaltyProgram::MAX_POINTS],
            'data.reward_name' => ['required', 'string', 'max:'.SaveLoyaltyProgram::MAX_REWARD_LENGTH, 'not_regex:/\x00/'],
        ])->validate()['data'];
        $key = ['request_id' => strtolower($details['request_id'])];

        return DB::transaction(function () use ($customerId, $details, $key): LoyaltyMovement {
            $customer = Customer::query()->lockForUpdate()->find($customerId);

            if ($customer === null) {
                throw ValidationException::withMessages(['data.reward_name' => 'Selecione um cliente desta empresa.']);
            }

            $movement = LoyaltyMovement::query()->where($key)->first();

            if ($movement === null) {
                $program = LoyaltyProgram::query()->where('is_enabled', true)->first();

                if (! $customer->is_active || $program === null) {
                    throw ValidationException::withMessages(['data.reward_name' => 'O cliente e o programa devem estar ativos para resgatar.']);
                }

                if ($program->reward_points !== (int) $details['reward_points'] || $program->reward_name !== $details['reward_name']) {
                    throw ValidationException::withMessages(['data.reward_name' => 'A recompensa mudou. Abra novamente a confirmação.']);
                }

                $balance = LoyaltyMovement::query()->where('customer_id', $customer->id)->sum('points');

                if ($balance < $program->reward_points) {
                    throw ValidationException::withMessages(['data.reward_name' => 'O cliente não tem pontos suficientes para o resgate.']);
                }

                $movement = LoyaltyMovement::query()->createOrFirst($key, [
                    'customer_id' => $customer->id,
                    'created_by' => Auth::id(),
                    'points' => -$program->reward_points,
                    'reward_name' => $program->reward_name,
                ]);
            }

            if ($movement->customer_id !== $customerId || $movement->created_by !== Auth::id()
                || $movement->points !== -(int) $details['reward_points'] || $movement->reward_name !== $details['reward_name']) {
                throw ValidationException::withMessages(['data.reward_name' => 'Esta solicitação já registrou outro resgate.']);
            }

            return $movement;
        }, attempts: 3);
    }
}
