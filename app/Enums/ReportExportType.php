<?php

namespace App\Enums;

enum ReportExportType: string
{
    case Appointments = 'gerencial';
    case Financial = 'financeiro';
}
