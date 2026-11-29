<?php

namespace App\Actions\Commissions;

use App\Models\Appointment;
use App\Models\Commission;
use App\Models\FinancialEntry;
use App\Models\Professional;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use RuntimeException;

class AccrueAppointmentCommission
{
    /** Called inside the appointment payment transaction. */
    public function handle(Appointment $appointment, FinancialEntry $entry): void
    {
        $professional = Professional::query()->sharedLock()->findOrFail($appointment->professional_id);
        $rate = $professional->commission_rate;
        $amount = BigDecimal::of($entry->amount)->multipliedBy($rate)->dividedBy('100', 2, RoundingMode::HalfUp);

        if ($amount->isZero()) {
            return;
        }

        $commission = Commission::query()->create([
            'professional_id' => $professional->id,
            'financial_entry_id' => $entry->id,
            'rate' => $rate,
            'base_amount' => $entry->amount,
            'amount' => (string) $amount,
            'currency' => $entry->currency,
            'earned_at' => $entry->created_at,
        ]);

        if (! $commission->exists) {
            throw new RuntimeException('The commission could not be saved.');
        }
    }
}
