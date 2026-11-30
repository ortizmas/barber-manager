<?php

namespace App\Actions\Loyalty;

use App\Models\LoyaltyProgram;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class SaveLoyaltyProgram
{
    public const MAX_POINTS = 2147483647;

    public const MAX_REWARD_LENGTH = 120;

    public function handle(array $data): LoyaltyProgram
    {
        Gate::authorize('manage', LoyaltyProgram::class);

        if (is_string($data['reward_name'] ?? null)) {
            $data['reward_name'] = trim($data['reward_name']);
        }

        $pointsRules = ['bail', 'required', 'integer', 'regex:/\A[0-9]+\z/', 'between:1,'.self::MAX_POINTS];
        $attributes = Validator::make(['data' => $data], [
            'data.is_enabled' => ['required', 'boolean'],
            'data.points_per_transaction' => $pointsRules,
            'data.reward_points' => $pointsRules,
            'data.reward_name' => ['required', 'string', 'max:'.self::MAX_REWARD_LENGTH, 'not_regex:/\x00/'],
        ], [], [
            'data.is_enabled' => 'programa ativo',
            'data.points_per_transaction' => 'pontos por operação',
            'data.reward_points' => 'pontos para resgate',
            'data.reward_name' => 'recompensa',
        ])->validate()['data'];

        return LoyaltyProgram::query()->updateOrCreate(
            ['tenant_id' => app(TenantContext::class)->id()],
            $attributes,
        );
    }
}
