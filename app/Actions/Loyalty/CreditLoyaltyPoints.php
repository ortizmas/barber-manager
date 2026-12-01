<?php

namespace App\Actions\Loyalty;

use App\Enums\FinancialCategoryType;
use App\Enums\InventoryOrderType;
use App\Enums\PlanFeature;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\FinancialEntry;
use App\Models\LoyaltyMovement;
use App\Models\LoyaltyProgram;
use App\Services\Subscriptions\PlanAccess;
use App\Support\Tenancy\TenantContext;

class CreditLoyaltyPoints
{
    public function handle(FinancialEntry $entry): void
    {
        if ($entry->tenant_id !== app(TenantContext::class)->id()
            || $entry->type !== FinancialCategoryType::Income || $entry->voided_at !== null) {
            return;
        }

        $program = LoyaltyProgram::query()->where('is_enabled', true)->first();
        if ($program === null || ! app(PlanAccess::class)->allows(PlanFeature::Loyalty)) {
            return;
        }

        $customerId = $entry->appointment_id !== null
            ? Appointment::query()->whereKey($entry->appointment_id)->value('customer_id')
            : $entry->inventoryOrder()->where('type', InventoryOrderType::Sale->value)->value('customer_id');

        if ($customerId === null || ! Customer::query()->whereKey($customerId)->where('is_active', true)->exists()) {
            return;
        }

        LoyaltyMovement::query()->createOrFirst(['financial_entry_id' => $entry->id], [
            'customer_id' => $customerId,
            'created_by' => $entry->created_by,
            'points' => $program->points_per_transaction,
        ]);
    }
}
