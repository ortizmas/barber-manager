<?php

namespace App\Services\Reports;

use App\Enums\Permission;
use App\Enums\PlanFeature;
use App\Models\FinancialEntry;
use App\Models\FinancialObligation;
use App\Services\Subscriptions\PlanAccess;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class FinancialReport
{
    public static function canView(): bool
    {
        return Gate::allows('viewAny', FinancialEntry::class) && Gate::allows(Permission::ReportsView->value)
            && app(PlanAccess::class)->allows(PlanFeature::FinancialReports);
    }

    public function validateFilters(array $filters): array
    {
        return Validator::make(['data' => $filters], [
            'data.from' => ['bail', 'required', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
            'data.until' => ['bail', 'required', 'date_format:Y-m-d', 'not_regex:/^0000-/', 'after_or_equal:data.from'],
            'data.branch_id' => ['bail', 'nullable', 'integer', 'min:1',
                Rule::exists('branches', 'id')->where('tenant_id', app(TenantContext::class)->id()),
            ],
        ], [], [
            'data.from' => 'data inicial',
            'data.until' => 'data final',
            'data.branch_id' => 'unidade',
        ])->validate()['data'];
    }

    public function handle(array $filters): array
    {
        abort_unless(static::canView(), 403);
        $filters = $this->validateFilters($filters);
        $branchId = $filters['branch_id'] ?? null;
        $today = CarbonImmutable::now(app(TenantContext::class)->get()->timezone)->toDateString();

        $entries = FinancialEntry::query()
            ->whereNull('financial_entries.voided_at')
            ->whereBetween('financial_entries.occurred_on', [$filters['from'], $filters['until']])
            ->when($branchId !== null, fn (Builder $query) => $query->where('financial_entries.branch_id', $branchId));

        $realized = (clone $entries)->toBase()->select('currency')->selectRaw(<<<'SQL'
            COALESCE(SUM(amount) FILTER (WHERE type = 'income'), 0.00) AS income,
            COALESCE(SUM(amount) FILTER (WHERE type = 'expense'), 0.00) AS expenses,
            SUM(CASE WHEN type = 'income' THEN amount ELSE -amount END) AS balance
            SQL)->groupBy('currency')->orderBy('currency')->get();

        $pending = FinancialObligation::query()
            ->whereNull(['financial_entry_id', 'canceled_at'])
            ->whereBetween('due_on', [$filters['from'], $filters['until']])
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->toBase()->select('currency')->selectRaw(<<<'SQL'
                COALESCE(SUM(amount) FILTER (WHERE type = 'income'), 0.00) AS receivable,
                COALESCE(SUM(amount) FILTER (WHERE type = 'expense'), 0.00) AS payable,
                COALESCE(SUM(amount) FILTER (WHERE type = 'income' AND due_on < ?), 0.00) AS overdue_receivable,
                COALESCE(SUM(amount) FILTER (WHERE type = 'expense' AND due_on < ?), 0.00) AS overdue_payable
                SQL, [$today, $today])
            ->groupBy('currency')->orderBy('currency')->get();

        $categories = $entries->toBase()->join('financial_categories', fn (JoinClause $join) => $join
            ->on('financial_categories.tenant_id', 'financial_entries.tenant_id')
            ->on('financial_categories.id', 'financial_entries.financial_category_id'))
            ->select('financial_entries.currency', 'financial_entries.type', 'financial_categories.name')
            ->selectRaw('SUM(financial_entries.amount) AS total')
            ->groupBy('financial_entries.currency', 'financial_entries.type', 'financial_categories.id', 'financial_categories.name')
            ->orderBy('financial_entries.currency')->orderBy('financial_entries.type')->orderBy('financial_categories.name')->orderBy('financial_categories.id')
            ->simplePaginate(25);

        return compact('realized', 'pending', 'categories');
    }
}
