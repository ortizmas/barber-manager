@if (\App\Services\Reports\ExportReportCsv::canExport($type))
    <form class="mt-3" method="POST" action="{{ route('company.reports.export', ['tenant' => filament()->getTenant(), 'report' => $type->value]) }}">
        @csrf
        @foreach ($filters as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <x-filament::button type="submit" color="gray" icon="heroicon-m-arrow-down-tray">
            Exportar CSV
        </x-filament::button>
    </form>
@endif
