<?php

namespace App\Http\Controllers;

use App\Enums\ReportExportType;
use App\Models\Tenant;
use App\Services\Reports\ExportReportCsv;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    public function __invoke(Request $request, Tenant $tenant, ReportExportType $report, ExportReportCsv $export): StreamedResponse
    {
        return $export->handle($report, $request->only(['from', 'until', 'branch_id', 'grouping']));
    }
}
