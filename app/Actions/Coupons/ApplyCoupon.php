<?php

namespace App\Actions\Coupons;

use App\Enums\CouponType;
use App\Enums\PlanFeature;
use App\Models\Coupon;
use App\Models\FinancialEntry;
use App\Services\Subscriptions\PlanAccess;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ApplyCoupon
{
    public static function validateCode(mixed $code): ?string
    {
        $code = Coupon::normalizeCode($code);

        return Validator::make(['data' => ['coupon_code' => $code === '' ? null : $code]], [
            'data.coupon_code' => ['bail', 'nullable', 'string', 'max:'.Coupon::CODE_LENGTH, Coupon::CODE_PATTERN],
        ], ['data.coupon_code.regex' => 'Informe um código de cupom válido.'])->validate()['data']['coupon_code'];
    }

    /** Called inside the payment transaction. The coupon row serializes uses and configuration updates. */
    public function quote(?string $code, string $amount, string $currency, string $date): ?array
    {
        if ($code === null) {
            return null;
        }

        if (! app(PlanAccess::class)->allows(PlanFeature::Loyalty)) {
            throw ValidationException::withMessages(['data.coupon_code' => 'Cupons estão indisponíveis no plano da empresa.']);
        }

        $coupon = Coupon::query()->where('code', $code)->lockForUpdate()->first();

        if ($coupon === null || ! $coupon->is_active
            || ($coupon->starts_on !== null && $coupon->starts_on->toDateString() > $date)
            || ($coupon->ends_on !== null && $coupon->ends_on->toDateString() < $date)
            || ($coupon->currency !== null && $coupon->currency !== $currency)
            || ($coupon->max_uses !== null && $coupon->redemptions()->count() >= $coupon->max_uses)) {
            throw ValidationException::withMessages(['data.coupon_code' => 'Cupom indisponível para esta operação.']);
        }

        $gross = BigDecimal::of($amount);
        $discount = match ($coupon->type) {
            CouponType::Fixed => BigDecimal::of($coupon->discount_value),
            CouponType::Percentage => $gross->multipliedBy($coupon->discount_value)->dividedBy('100', 2, RoundingMode::HalfUp),
        };
        $net = $gross->minus($discount);

        if ($discount->isZero() || $net->isLessThan('0.01')) {
            throw ValidationException::withMessages(['data.coupon_code' => 'O desconto precisa ser de ao menos um centavo e deixar um valor a pagar.']);
        }

        return ['coupon' => $coupon, 'gross' => (string) $gross, 'discount' => (string) $discount, 'net' => (string) $net];
    }

    public function record(?array $quote, FinancialEntry $entry): void
    {
        if ($quote === null) {
            return;
        }

        $quote['coupon']->redemptions()->create([
            'financial_entry_id' => $entry->id,
            'code' => $quote['coupon']->code,
            'gross_amount' => $quote['gross'],
            'discount_amount' => $quote['discount'],
            'net_amount' => $quote['net'],
        ]);
    }
}
