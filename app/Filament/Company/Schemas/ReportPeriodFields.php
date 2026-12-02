<?php

namespace App\Filament\Company\Schemas;

use App\Models\Branch;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;

class ReportPeriodFields
{
    public static function make(): array
    {
        return [
            DatePicker::make('from')->label('Data inicial')->format('Y-m-d')->required(),
            DatePicker::make('until')->label('Data final')->format('Y-m-d')->required(),
            Select::make('branch_id')->label('Unidade')->placeholder('Todas')->searchable()
                ->options(fn () => Branch::withTrashed()->orderBy('name')->limit(30)->pluck('name', 'id')->all())
                ->getSearchResultsUsing(fn (string $search) => Branch::withTrashed()
                    ->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn ($value) => filter_var($value, FILTER_VALIDATE_INT) !== false
                    ? Branch::withTrashed()->whereKey($value)->value('name') : null),
        ];
    }
}
