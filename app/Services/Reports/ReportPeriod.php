<?php

namespace App\Services\Reports;

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ReportPeriod
{
    public static function validate(array $filters, array $rules = [], array $attributes = []): array
    {
        return Validator::make(['data' => $filters], [
            'data.from' => ['bail', 'required', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
            'data.until' => ['bail', 'required', 'date_format:Y-m-d', 'not_regex:/^0000-/', 'after_or_equal:data.from'],
            'data.branch_id' => ['bail', 'nullable', 'integer', 'min:1',
                Rule::exists('branches', 'id')->where('tenant_id', app(TenantContext::class)->id()),
            ],
        ] + $rules, [], [
            'data.from' => 'data inicial',
            'data.until' => 'data final',
            'data.branch_id' => 'unidade',
        ] + $attributes)->validate()['data'];
    }
}
