<?php

namespace App\Services\Reports;

use App\Enums\FinancialCategoryType;
use App\Enums\Permission;
use App\Enums\ReportExportType;
use App\Services\Support\CompanySupport;
use App\Support\Tenancy\TenantContext;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportReportCsv
{
    public static function canExport(ReportExportType $type): bool
    {
        return Gate::allows(Permission::ReportsExport->value) && match ($type) {
            ReportExportType::Appointments => AppointmentReport::canView(),
            ReportExportType::Financial => FinancialReport::canView(),
        };
    }

    public function handle(ReportExportType $type, array $filters): StreamedResponse
    {
        abort_unless(self::canExport($type), 403);

        $service = match ($type) {
            ReportExportType::Appointments => app(AppointmentReport::class),
            ReportExportType::Financial => app(FinancialReport::class),
        };
        $filters = $service->validateFilters($filters);
        $report = $service->handle($filters, paginate: false);

        $tenantId = app(TenantContext::class)->id();
        $actorId = auth()->id();

        DB::table('report_exports')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $actorId,
            'support_session_id' => app(CompanySupport::class)->auditSessionId($tenantId, $actorId),
            'type' => $type->value,
            'filters' => json_encode($filters, JSON_THROW_ON_ERROR),
            'requested_at' => now('UTC'),
        ]);

        $rows = match ($type) {
            ReportExportType::Appointments => $this->appointments($report),
            ReportExportType::Financial => $this->financial($report),
        };

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new RuntimeException('Unable to open CSV output.');
            }

            try {
                fwrite($output, "\xEF\xBB\xBF");
                foreach ($rows as $row) {
                    fputcsv($output, $row, separator: ';', escape: '', eol: "\r\n");
                }
            } finally {
                fclose($output);
            }
        }, "relatorio-{$type->value}-{$filters['from']}-{$filters['until']}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function appointments(array $report): Generator
    {
        yield [$report['grouping']->getLabel(), 'Agendamentos', 'Concluídos', 'Cancelados', 'Ausências'];

        $summary = $report['summary'];
        yield ['Total', $summary->total, $summary->completed, $summary->canceled, $summary->no_show];

        foreach ($report['breakdown'] as $row) {
            yield [$this->safeLabel($row->name), $row->total, $row->completed, $row->canceled, $row->no_show];
        }
    }

    private function financial(array $report): Generator
    {
        yield ['Seção', 'Indicador', 'Tipo', 'Moeda', 'Valor'];

        foreach ($report['realized'] as $row) {
            yield ['Realizado', 'Receitas', '', $row->currency, $this->decimal($row->income)];
            yield ['Realizado', 'Despesas', '', $row->currency, $this->decimal($row->expenses)];
            yield ['Realizado', 'Saldo realizado', '', $row->currency, $this->decimal($row->balance)];
        }

        foreach ($report['pending'] as $row) {
            yield ['Contas em aberto', 'A receber', '', $row->currency, $this->decimal($row->receivable)];
            yield ['Contas em aberto', 'A pagar', '', $row->currency, $this->decimal($row->payable)];
            yield ['Contas em aberto', 'A receber vencido', '', $row->currency, $this->decimal($row->overdue_receivable)];
            yield ['Contas em aberto', 'A pagar vencido', '', $row->currency, $this->decimal($row->overdue_payable)];
        }

        foreach ($report['categories'] as $row) {
            yield [
                'Por categoria', $this->safeLabel($row->name),
                FinancialCategoryType::from($row->type)->getLabel(), $row->currency, $this->decimal($row->total),
            ];
        }
    }

    private function safeLabel(string $label): string
    {
        return preg_match('/^(?:[\t\r\n]|[\p{Z}\p{C}]*[=+@\-＝＋＠－])/u', $label) ? '[texto] '.$label : $label;
    }

    private function decimal(string $amount): string
    {
        return str_replace('.', ',', $amount);
    }
}
