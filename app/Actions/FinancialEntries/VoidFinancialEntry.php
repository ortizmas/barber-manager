<?php

namespace App\Actions\FinancialEntries;

use App\Models\Branch;
use App\Models\CashSession;
use App\Models\FinancialEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class VoidFinancialEntry
{
    public function handle(FinancialEntry $entry, string $reason): FinancialEntry
    {
        Gate::authorize('void', $entry);
        $reason = Validator::make(['reason' => trim($reason)], [
            'reason' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
        ], [], ['reason' => 'motivo'])->validate()['reason'];

        return DB::transaction(function () use ($entry, $reason): FinancialEntry {
            Branch::withTrashed()->sharedLock()->findOrFail($entry->branch_id);
            $record = FinancialEntry::query()->lockForUpdate()->findOrFail($entry->id);

            if ($record->voided_at !== null) {
                throw ValidationException::withMessages(['reason' => 'Este lançamento já foi cancelado.']);
            }

            if ($record->cash_session_id !== null && CashSession::query()->whereKey($record->cash_session_id)->whereNotNull('closed_at')->exists()) {
                throw ValidationException::withMessages(['reason' => 'Este lançamento pertence a um caixa fechado.']);
            }

            if ($record->appointment_id !== null) {
                throw ValidationException::withMessages(['reason' => 'Este lançamento está vinculado a um pagamento de atendimento.']);
            }

            if ($record->commission_id !== null) {
                throw ValidationException::withMessages(['reason' => 'Este lançamento está vinculado ao pagamento de uma comissão.']);
            }

            if ($record->clubCycle()->exists()) {
                throw ValidationException::withMessages(['reason' => 'Este lançamento está vinculado a um ciclo do clube.']);
            }

            if ($record->inventoryOrder()->exists()) {
                throw ValidationException::withMessages(['reason' => 'Este lançamento está vinculado a uma compra ou venda de produtos.']);
            }

            if ($record->obligation()->exists()) {
                throw ValidationException::withMessages(['reason' => 'Este lançamento está vinculado à baixa de uma conta.']);
            }

            $record->forceFill([
                'voided_at' => CarbonImmutable::now('UTC'),
                'voided_by' => Auth::id(),
                'void_reason' => $reason,
            ]);

            if (! $record->save()) {
                throw new RuntimeException('The financial entry could not be voided.');
            }

            return $record;
        });
    }
}
