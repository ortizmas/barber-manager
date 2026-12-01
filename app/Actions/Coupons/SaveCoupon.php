<?php

namespace App\Actions\Coupons;

use App\Enums\CouponType;
use App\Models\Coupon;
use App\Support\FinancialAmount;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveCoupon
{
    public function handle(array $data, ?Coupon $coupon = null): Coupon
    {
        Gate::authorize($coupon === null ? 'create' : 'update', $coupon ?? Coupon::class);

        $data['code'] = Coupon::normalizeCode($data['code'] ?? null);
        $data['type'] = ($data['type'] ?? null) instanceof CouponType ? $data['type']->value : ($data['type'] ?? null);
        $data['discount_value'] = FinancialAmount::normalize($data['discount_value'] ?? null);
        $dateRules = ['bail', 'nullable', 'date_format:Y-m-d', 'not_regex:/^0000-/'];
        $discountRules = FinancialAmount::RULES;
        if ($data['type'] === CouponType::Percentage->value) {
            $discountRules[] = 'lt:100';
        }

        $attributes = Validator::make(['data' => $data], [
            'data.code' => ['bail', 'required', 'string', 'max:'.Coupon::CODE_LENGTH, Coupon::CODE_PATTERN],
            'data.type' => ['required', Rule::enum(CouponType::class)],
            'data.discount_value' => $discountRules,
            'data.starts_on' => $dateRules,
            'data.ends_on' => [...$dateRules, Rule::when(filled($data['starts_on'] ?? null), 'after_or_equal:data.starts_on')],
            'data.max_uses' => ['nullable', 'integer', 'between:1,2147483647'],
            'data.is_active' => ['required', 'boolean'],
        ], [
            'data.code.regex' => 'Use letras, números, hífens ou sublinhados no código.',
            'data.discount_value.lt' => 'O percentual precisa ser inferior a 100%.',
        ], [
            'data.code' => 'código',
            'data.type' => 'tipo',
            'data.discount_value' => 'desconto',
            'data.starts_on' => 'início da validade',
            'data.ends_on' => 'fim da validade',
            'data.max_uses' => 'limite de usos',
            'data.is_active' => 'situação',
        ])->validate()['data'];

        $attributes['currency'] = $attributes['type'] === CouponType::Fixed->value
            ? ($coupon?->currency ?? app(TenantContext::class)->get()->currency)
            : null;
        foreach (['starts_on', 'ends_on', 'max_uses'] as $field) {
            if (array_key_exists($field, $attributes) && $attributes[$field] === '') {
                $attributes[$field] = null;
            }
        }

        $coupon ??= new Coupon;
        try {
            $coupon->fill($attributes)->saveOrFail();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['data.code' => 'Já existe um cupom com este código.']);
        }

        return $coupon;
    }
}
