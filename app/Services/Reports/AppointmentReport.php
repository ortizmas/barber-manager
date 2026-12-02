<?php

namespace App\Services\Reports;

use App\Enums\AppointmentReportGrouping;
use App\Enums\Permission;
use App\Models\Appointment;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AppointmentReport
{
    public static function canView(): bool
    {
        return Gate::allows('viewAny', Appointment::class) && Gate::allows(Permission::ReportsView->value);
    }

    public function validateFilters(array $filters): array
    {
        abort_unless(static::canView(), 403);

        $validated = ReportPeriod::validate($filters, [
            'data.grouping' => ['required', Rule::enum(AppointmentReportGrouping::class)],
        ], ['data.grouping' => 'agrupamento']);
        $grouping = $validated['grouping'];
        $validated['grouping'] = $grouping instanceof AppointmentReportGrouping ? $grouping->value : $grouping;

        return $validated;
    }

    public function handle(array $filters, bool $paginate = true): array
    {
        $filters = $this->validateFilters($filters);
        $timezone = app(TenantContext::class)->get()->timezone;
        $from = CarbonImmutable::parse($filters['from'], $timezone)->startOfDay()->utc();
        $until = CarbonImmutable::parse($filters['until'], $timezone)->addDay()->startOfDay()->utc();
        $grouping = AppointmentReportGrouping::from($filters['grouping']);
        [$table, $foreignKey] = match ($grouping) {
            AppointmentReportGrouping::Professional => ['professionals', 'professional_id'],
            AppointmentReportGrouping::Service => ['services', 'service_id'],
        };
        $branchId = $filters['branch_id'] ?? null;

        $records = Appointment::query()
            ->where('appointments.starts_at', '>=', $from)
            ->where('appointments.starts_at', '<', $until)
            ->when($branchId !== null, fn (Builder $query) => $query->where('appointments.branch_id', $branchId))
            ->toBase()
            ->selectRaw(<<<'SQL'
                COUNT(*) AS total,
                COUNT(*) FILTER (WHERE appointments.status = 'completed') AS completed,
                COUNT(*) FILTER (WHERE appointments.status = 'canceled') AS canceled,
                COUNT(*) FILTER (WHERE appointments.status = 'no_show') AS no_show
                SQL);

        $summary = (clone $records)->first();
        $breakdown = $records
            ->join($table, fn (JoinClause $join) => $join->on("{$table}.tenant_id", 'appointments.tenant_id')
                ->on("{$table}.id", "appointments.{$foreignKey}"))
            ->addSelect("{$table}.id", "{$table}.name")
            ->groupBy("{$table}.id", "{$table}.name")
            ->orderByDesc('total')->orderBy("{$table}.name")->orderBy("{$table}.id");

        $breakdown = $paginate ? $breakdown->simplePaginate(25) : $breakdown->lazy(500);

        return compact('summary', 'breakdown', 'grouping');
    }
}
