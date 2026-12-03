<?php

namespace App\Filament\Company\Resources\WorkSchedules;

use App\Enums\Weekday;
use App\Filament\Company\Resources\WorkSchedules\Pages\CreateWorkSchedule;
use App\Filament\Company\Resources\WorkSchedules\Pages\EditWorkSchedule;
use App\Filament\Company\Resources\WorkSchedules\Pages\ListWorkSchedules;
use App\Models\Branch;
use App\Models\WorkSchedule;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class WorkScheduleResource extends Resource
{
    protected static ?string $model = WorkSchedule::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'horarios-de-trabalho';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Agendamentos';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'horário de trabalho';

    protected static ?string $pluralModelLabel = 'horários de trabalho';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Escala de trabalho')
                ->description(fn (): string => 'Fuso horário: '.(app(TenantContext::class)->get()?->timezone ?? config('tenant.defaults.timezone')))
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    Select::make('professional_id')->label('Profissional')
                        ->relationship('professional', 'name')->searchable()->required()
                        ->saveRelationshipsUsing(null),
                    Select::make('branch_id')->label('Unidade')
                        ->relationship('branch', 'name', modifyQueryUsing: fn (Builder $query, ?WorkSchedule $record): Builder => $query
                            ->where(fn (Builder $query): Builder => $query->whereNull('deleted_at')
                                ->when($record?->branch_id, fn (Builder $query, int $branchId): Builder => $query->orWhereKey($branchId))))
                        ->getOptionLabelFromRecordUsing(fn (Branch $branch): string => $branch->name.($branch->trashed() ? ' (removida)' : ''))
                        ->searchable(['name'])->required()
                        ->saveRelationshipsUsing(null),
                    Select::make('period')->label('Aplicar horário a')
                        ->options(['recurring' => 'Todas as semanas', 'week' => 'Uma semana específica', 'month' => 'Um mês específico'])
                        ->default('recurring')->required()->live()->visibleOn('create'),
                    DatePicker::make('reference_date')->label('Data de referência')->format('Y-m-d')
                        ->helperText('Escolha qualquer data da semana ou do mês desejado.')
                        ->visible(fn (Get $get, string $operation): bool => $operation === 'create' && in_array($get('period'), ['week', 'month'], true))
                        ->required(),
                    CheckboxList::make('weekdays')->label('Dias da semana')->options(Weekday::class)
                        ->columns(['default' => 2, 'md' => 4])->columnSpanFull()->required()->visibleOn('create')
                        ->hintActions([
                            Action::make('weekdaysOnly')->label('Segunda a sexta')
                                ->action(fn (Set $set) => $set('weekdays', range(1, 5))),
                            Action::make('allDays')->label('Todos os dias')
                                ->action(fn (Set $set) => $set('weekdays', range(1, 7))),
                        ]),
                    Select::make('weekday')->label('Dia da semana')->options(Weekday::class)->required()
                        ->disabled(fn (?WorkSchedule $record): bool => $record?->work_date !== null)
                        ->visibleOn('edit'),
                    DatePicker::make('work_date')->label('Data do turno')->displayFormat('d/m/Y')
                        ->disabled()->dehydrated(false)->visible(fn (?WorkSchedule $record): bool => $record?->work_date !== null),
                    Toggle::make('is_active')->label('Ativo')->default(true),
                    TimePicker::make('starts_at')->label('Início')->seconds(false)->format('H:i')->required(),
                    TimePicker::make('ends_at')->label('Término')->seconds(false)->format('H:i')->required(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('professional.name')->label('Profissional')->searchable()->sortable(),
                TextColumn::make('branch.name')->label('Unidade')->sortable(),
                TextColumn::make('work_date')->label('Data')->date('d/m/Y')->placeholder('Semanal')->sortable(),
                TextColumn::make('weekday')->label('Dia da semana')->sortable(),
                TextColumn::make('starts_at')->label('Início')->formatStateUsing(fn (string $state): string => substr($state, 0, 5))->sortable(),
                TextColumn::make('ends_at')->label('Término')->formatStateUsing(fn (string $state): string => substr($state, 0, 5))->sortable(),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->filters([
                SelectFilter::make('branch_id')->label('Unidade')->relationship('branch', 'name')->searchable(),
                SelectFilter::make('weekday')->label('Dia da semana')->options(Weekday::class),
                TernaryFilter::make('is_active')->label('Situação')->trueLabel('Ativos')->falseLabel('Inativos'),
            ])
            ->recordActions([EditAction::make()])
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('weekday')->orderBy('starts_at'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWorkSchedules::route('/'),
            'create' => CreateWorkSchedule::route('/criar'),
            'edit' => EditWorkSchedule::route('/{record}/editar'),
        ];
    }
}
