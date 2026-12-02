<?php

namespace App\Actions\SubscriptionCheckouts;

use App\Enums\SubscriptionCheckoutStatus;
use App\Models\SubscriptionCheckout;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateSubscriptionCheckout
{
    public function handle(SubscriptionCheckout $checkout, array $attributes): SubscriptionCheckout
    {
        return DB::transaction(function () use ($checkout, $attributes): SubscriptionCheckout {
            $current = SubscriptionCheckout::query()->lockForUpdate()->findOrFail($checkout->id);
            if ($current->gateway_session_id !== null && $current->gateway_session_id !== $attributes['gateway_session_id']) {
                throw ValidationException::withMessages(['checkout' => 'A sessão informada pelo gateway diverge da registrada.']);
            }

            if ($current->status->isFinal()
                || ($current->status === SubscriptionCheckoutStatus::Processing && $attributes['status'] === SubscriptionCheckoutStatus::Open)) {
                return $current;
            }

            $current->forceFill($attributes + [
                'confirmed_at' => $attributes['status'] === SubscriptionCheckoutStatus::Paid ? now('UTC') : null,
            ])->saveOrFail();

            return $current;
        });
    }
}
