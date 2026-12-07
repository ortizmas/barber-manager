<?php

namespace App\Filament\Company\Resources\Customers;

use App\Filament\Company\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Company\Resources\Customers\Pages\EditCustomer;
use App\Filament\Company\Resources\Customers\Pages\ListCustomers;
use App\Models\Customer;
use App\Support\ContactDetails;
use BackedEnum;
use Filament\Actions\EditAction;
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
use UnitEnum;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'clientes';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'cliente';

    protected static ?string $pluralModelLabel = 'clientes';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Dados do cliente')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nome')->required()->maxLength(ContactDetails::NAME_MAX_LENGTH),
                    TextInput::make('phone')->label('Telefone')->tel()->maxLength(ContactDetails::PHONE_MAX_LENGTH),
                    TextInput::make('email')->label('E-mail')->email()->maxLength(ContactDetails::EMAIL_MAX_LENGTH),
                    Toggle::make('is_active')->label('Ativo')->default(true),
                ]),
            Section::make('Autorizações de contato')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    Toggle::make('whatsapp_consent')->label('Cliente autorizou contato pelo WhatsApp')
                        ->default(false)
                        ->formatStateUsing(fn (?Customer $record): bool => $record?->whatsapp_consented_at !== null)
                        ->helperText('Registre a autorização do cliente. Alterar o número revoga a autorização anterior.'),
                    Toggle::make('reminder_email_consent')->label('Cliente autorizou lembretes por e-mail')
                        ->default(false)
                        ->formatStateUsing(fn (?Customer $record): bool => $record?->reminder_email_consented_at !== null)
                        ->helperText('Alterar o endereço revoga a autorização anterior.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->searchPlaceholder('Buscar clientes')
            ->columns([
                TextColumn::make('name')->label('Nome')->weight('semibold')->searchable()->sortable(),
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
            'index' => ListCustomers::route('/'),
            'create' => CreateCustomer::route('/criar'),
            'edit' => EditCustomer::route('/{record}/editar'),
        ];
    }
}
