<?php

namespace App\Actions\CashSessions;

use App\Models\Branch;
use App\Models\CashSession;
use App\Support\FinancialAmount;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class OpenCashSession
{
    public function handle(array $data, string $requestId): CashSession
    {
        Gate::authorize('create', CashSession::class);

        $data['opening_amount'] = FinancialAmount::normalize($data['opening_amount'] ?? null);
        $values = Validator::make(['data' => $data, 'request_id' => $requestId], [
            'data.branch_id' => ['required', 'integer', 'min:1'],
            'data.opening_amount' => FinancialAmount::NON_NEGATIVE_RULES,
            'request_id' => ['required', 'uuid'],
        ], [], [
            'data.branch_id' => 'unidade',
            'data.opening_amount' => 'saldo inicial',
        ])->validate()['data'];

        return DB::transaction(function () use ($values, $requestId): CashSession {
            $branch = Branch::query()->where('is_active', true)->lockForUpdate()->find($values['branch_id']);

            $key = ['request_id' => strtolower($requestId)];
            $amount = FinancialAmount::decimal($values['opening_amount']);
            $existing = CashSession::query()->where($key)->first();

            if ($existing !== null) {
                return $this->replay($existing, $values, $amount);
            }

            if ($branch === null || CashSession::query()->where('branch_id', $branch->id)->whereNull('closed_at')->exists()) {
                throw ValidationException::withMessages([
                    'data.branch_id' => $branch === null
                        ? 'Selecione uma unidade ativa desta empresa.'
                        : 'Esta unidade já tem um caixa aberto.',
                ]);
            }

            $session = CashSession::query()->createOrFirst($key, [
                'branch_id' => $branch->id,
                'currency' => app(TenantContext::class)->get()->currency,
                'opening_amount' => $amount,
                'opened_by' => Auth::id(),
                'opened_at' => CarbonImmutable::now('UTC'),
            ]);

            return $this->replay($session, $values, $amount);
        });
    }

    private function replay(CashSession $session, array $values, string $amount): CashSession
    {
        if ($session->branch_id !== (int) $values['branch_id'] || $session->opened_by !== Auth::id() || $session->opening_amount !== $amount) {
            throw ValidationException::withMessages(['data.branch_id' => 'Esta solicitação já abriu outro caixa.']);
        }

        return $session;
    }
}
