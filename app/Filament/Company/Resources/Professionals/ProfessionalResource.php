<?php

namespace App\Filament\Company\Resources\Professionals;

use App\Filament\Company\Resources\Professionals\Pages\CreateProfessional;
use App\Filament\Company\Resources\Professionals\Pages\EditProfessional;
use App\Filament\Company\Resources\Professionals\Pages\ListProfessionals;
use App\Models\Professional;
use App\Models\Service;
use App\Support\ContactDetails;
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
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class ProfessionalResource extends Resource
{
    protected static ?string $model = Professional::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'profissionais';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'profissional';

    protected static ?string $pluralModelLabel = 'profissionais';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Cadastro')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nome')->required()->maxLength(ContactDetails::NAME_MAX_LENGTH),
                    TextInput::make('phone')->label('Telefone')->tel()->maxLength(ContactDetails::PHONE_MAX_LENGTH),
                    TextInput::make('email')->label('E-mail')->email()->maxLength(ContactDetails::EMAIL_MAX_LENGTH),
                    Toggle::make('is_active')->label('Ativo')->default(true),
                    Select::make('service_ids')
                        ->label('Serviços oferecidos')
                        ->placeholder('Abra a lista ou digite o nome de um serviço')
                        ->helperText('Selecione quantos serviços o profissional oferece. A lista abre com até 50 opções e a busca consulta o catálogo da empresa.')
                        ->multiple()
                        ->relationship('services', 'name', modifyQueryUsing: fn (Builder $query): Builder => $query
                            ->when(Gate::denies('viewAny', Service::class), fn (Builder $query): Builder => $query->whereRaw('1 = 0'))
                            ->orderByDesc('services.is_active')->orderBy('services.name')->orderBy('services.id'))
                        ->getOptionLabelFromRecordUsing(fn (Service $service): string => $service->is_active
                            ? $service->name
                            : $service->name.' (inativo)')
                        ->searchable(['services.name'])
                        ->preload()
                        ->optionsLimit(50)
                        ->searchDebounce(250)
                        ->searchingMessage('Buscando serviços…')
                        ->noSearchResultsMessage('Nenhum serviço encontrado.')
                        ->visible(fn (): bool => Gate::allows('viewAny', Service::class))
                        ->dehydrated()
                        ->saveRelationshipsUsing(null)
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable()->sortable(),
                TextColumn::make('phone')->label('Telefone')->searchable(),
                TextColumn::make('email')->label('E-mail')->searchable()->toggleable(),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->filters([TernaryFilter::make('is_active')->label('Situação')->trueLabel('Ativos')->falseLabel('Inativos')])
            ->recordActions([EditAction::make()])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProfessionals::route('/'),
            'create' => CreateProfessional::route('/criar'),
            'edit' => EditProfessional::route('/{record}/editar'),
        ];
    }
}
