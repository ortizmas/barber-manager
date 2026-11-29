<?php

namespace App\Actions\CashSessions;

use App\Models\Branch;
use App\Models\CashSession;
use App\Models\FinancialEntry;
use App\Support\FinancialAmount;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CloseCashSession
{
    public function handle(CashSession $session, mixed $countedAmount): CashSession
    {
        Gate::authorize('close', $session);
        $counted = Validator::make(['data' => ['counted_amount' => FinancialAmount::normalize($countedAmount)]], [
            'data.counted_amount' => FinancialAmount::NON_NEGATIVE_RULES,
        ], [], ['data.counted_amount' => 'valor contado'])->validate()['data']['counted_amount'];

        return DB::transaction(function () use ($session, $counted): CashSession {
            Branch::withTrashed()->lockForUpdate()->findOrFail($session->branch_id);
            $record = CashSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($record->closed_at !== null) {
                throw ValidationException::withMessages(['data.counted_amount' => 'Este caixa já foi fechado.']);
            }

            $movements = FinancialEntry::query()->where('cash_session_id', $record->id)->whereNull('voided_at')
                ->selectRaw("COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE -amount END), 0) AS total")
                ->first()->total;
            $expected = BigDecimal::of($record->opening_amount)->plus((string) $movements);
            $counted = BigDecimal::of(FinancialAmount::decimal($counted));

            $record->forceFill([
                'closed_at' => CarbonImmutable::now('UTC'),
                'closed_by' => Auth::id(),
                'expected_amount' => (string) $expected,
                'counted_amount' => (string) $counted,
                'difference_amount' => (string) $counted->minus($expected),
            ]);

            if (! $record->save()) {
                throw new RuntimeException('The cash session could not be closed.');
            }

            return $record;
        });
    }
}
