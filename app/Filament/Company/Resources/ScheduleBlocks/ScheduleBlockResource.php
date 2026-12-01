<?php

namespace App\Filament\Company\Resources\ScheduleBlocks;

use App\Actions\ScheduleBlocks\SaveScheduleBlock;
use App\Filament\Company\Resources\ScheduleBlocks\Pages\CreateScheduleBlock;
use App\Filament\Company\Resources\ScheduleBlocks\Pages\EditScheduleBlock;
use App\Filament\Company\Resources\ScheduleBlocks\Pages\ListScheduleBlocks;
use App\Models\Branch;
use App\Models\ScheduleBlock;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ScheduleBlockResource extends Resource
{
    protected static ?string $model = ScheduleBlock::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'bloqueios';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Agendamentos';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'bloqueio de horário';

    protected static ?string $pluralModelLabel = 'bloqueios e indisponibilidades';

    public static function timezone(): string
    {
        return app(TenantContext::class)->get()?->timezone ?? config('tenant.defaults.timezone');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Bloqueio')
                ->description(fn (): string => 'Fuso horário: '.static::timezone())
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    Select::make('professional_id')->label('Profissional')
                        ->relationship('professional', 'name')->searchable()
                        ->helperText('Sem profissional, o bloqueio vale para toda a unidade.')
                        ->requiredWithout('branch_id')->saveRelationshipsUsing(null),
                    Select::make('branch_id')->label('Unidade')
                        ->relationship('branch', 'name', modifyQueryUsing: fn (Builder $query, ?ScheduleBlock $record): Builder => $query
                            ->where(fn (Builder $query): Builder => $query->whereNull('deleted_at')
                                ->when($record?->branch_id, fn (Builder $query, int $branchId): Builder => $query->orWhereKey($branchId))))
                        ->getOptionLabelFromRecordUsing(fn (Branch $branch): string => $branch->name.($branch->trashed() ? ' (removida)' : ''))
                        ->searchable(['name'])
                        ->helperText('Sem unidade, o bloqueio do profissional vale em todas as unidades.')
                        ->requiredWithout('professional_id')->saveRelationshipsUsing(null),
                    TextInput::make('starts_at')->label('Início')->type('datetime-local')->required(),
                    TextInput::make('ends_at')->label('Término')->type('datetime-local')->required(),
                    TextInput::make('reason')->label('Motivo')->maxLength(SaveScheduleBlock::REASON_MAX_LENGTH),
                    Toggle::make('is_active')->label('Ativo')->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('starts_at')->label('Início')->dateTime('d/m/Y H:i', fn (): string => static::timezone())->sortable(),
                TextColumn::make('ends_at')->label('Término')->dateTime('d/m/Y H:i', fn (): string => static::timezone())->sortable(),
                TextColumn::make('professional.name')->label('Profissional')->placeholder('Todos'),
                TextColumn::make('branch.name')->label('Unidade')->placeholder('Todas'),
                TextColumn::make('reason')->label('Motivo')->placeholder('—')->searchable()->limit(60),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->filters([
                SelectFilter::make('professional_id')->label('Profissional')->relationship('professional', 'name')->searchable(),
                SelectFilter::make('branch_id')->label('Unidade')->relationship('branch', 'name')->searchable(),
                TernaryFilter::make('is_active')->label('Situação')->trueLabel('Ativos')->falseLabel('Inativos'),
            ])
            ->recordActions([EditAction::make()])
            ->defaultSort('starts_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScheduleBlocks::route('/'),
            'create' => CreateScheduleBlock::route('/criar'),
            'edit' => EditScheduleBlock::route('/{record}/editar'),
        ];
    }
}
