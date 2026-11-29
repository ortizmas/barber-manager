<?php

namespace App\Actions\FinancialObligations;

use App\Actions\FinancialEntries\RecordFinancialEntry;
use App\Models\FinancialObligation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ResolveFinancialObligation
{
    public function settle(FinancialObligation $obligation, array $payment): FinancialObligation
    {
        return $this->resolve($obligation, 'payment_method_id', function (FinancialObligation $record) use ($payment): array {
            $entry = app(RecordFinancialEntry::class)->forObligation($record, $payment);

            return ['financial_entry_id' => $entry->id];
        });
    }

    public function cancel(FinancialObligation $obligation, string $reason): FinancialObligation
    {
        return $this->resolve($obligation, 'reason', function () use ($reason): array {
            $validated = Validator::make(['data' => ['reason' => trim($reason)]], [
                'data.reason' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
            ], [], ['data.reason' => 'motivo'])->validate();

            return [
                'canceled_at' => CarbonImmutable::now('UTC'),
                'canceled_by' => Auth::id(),
                'cancel_reason' => $validated['data']['reason'],
            ];
        });
    }

    private function resolve(FinancialObligation $obligation, string $field, \Closure $attributes): FinancialObligation
    {
        Gate::authorize('update', $obligation);

        return DB::transaction(function () use ($obligation, $field, $attributes): FinancialObligation {
            $record = FinancialObligation::query()->lockForUpdate()->findOrFail($obligation->id);

            if (! $record->isOpen()) {
                throw ValidationException::withMessages(['data.'.$field => 'Esta conta já foi baixada ou cancelada.']);
            }

            if (! $record->forceFill($attributes($record))->save()) {
                throw new RuntimeException('The financial obligation could not be updated.');
            }

            return $record;
        });
    }
}
