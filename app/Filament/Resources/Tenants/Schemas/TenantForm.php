<?php

namespace App\Filament\Resources\Tenants\Schemas;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Rules\Cnpj;
use DateTimeZone;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class TenantForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identificação')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nome')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (string $operation, ?string $state, Set $set): void {
                                if ($operation === 'create' && filled($state)) {
                                    $set('slug', Str::slug($state));
                                }
                            }),
                        TextInput::make('slug')
                            ->label('Identificador (slug)')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->helperText('Usado na URL e como chave da empresa.'),
                        TextInput::make('document')
                            ->label('CNPJ')
                            ->maxLength(32)
                            ->rules([new Cnpj])
                            ->helperText('Opcional. Informe um CNPJ válido (com ou sem pontuação).'),
                        TextInput::make('email')
                            ->label('E-mail')
                            ->email()
                            ->maxLength(255),
                        TextInput::make('phone')
                            ->label('Telefone')
                            ->tel()
                            ->maxLength(32),
                    ]),

                Section::make('Acesso do proprietário')
                    ->description('Ao salvar, a unidade principal e o usuário proprietário são criados automaticamente. Um convite por e-mail é enviado para a definição da senha.')
                    ->columns(2)
                    ->visible(fn (string $operation): bool => $operation === 'create')
                    ->schema([
                        TextInput::make('owner_name')
                            ->label('Nome do proprietário')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->maxLength(255),
                        TextInput::make('owner_email')
                            ->label('E-mail do proprietário')
                            ->email()
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->maxLength(255)
                            ->unique(table: User::class, column: 'email'),
                        TextInput::make('branch_name')
                            ->label('Nome da unidade principal')
                            ->maxLength(255)
                            ->helperText('Opcional. Deixe em branco para usar o nome da empresa.'),
                    ]),

                Section::make('Operação')
                    ->columns(2)
                    ->schema([
                        Select::make('status')
                            ->label('Situação')
                            ->options(TenantStatus::class)
                            ->default(TenantStatus::Active->value)
                            ->required(),
                        TextInput::make('timezone')
                            ->label('Fuso horário')
                            ->required()
                            ->default('America/Sao_Paulo')
                            ->live(onBlur: true)
                            ->maxLength(64),
                        TextInput::make('currency')
                            ->label('Moeda')
                            ->required()
                            ->default('BRL')
                            ->maxLength(3),
                        DateTimePicker::make('trial_ends_at')
                            ->label('Fim do período de teste')
                            ->timezone(function (Get $get, ?Tenant $record): string {
                                $timezone = $get('timezone') ?? $record?->timezone;

                                return is_string($timezone) && in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
                                    ? $timezone
                                    : config('tenant.defaults.timezone');
                            })
                            ->helperText('Horário local da empresa. Na criação, um campo vazio usa a duração padrão.')
                            ->seconds(false)
                            ->native(false),
                    ]),

                Section::make('Identidade visual')
                    ->columns(2)
                    ->schema([
                        ColorPicker::make('primary_color')
                            ->label('Cor primária'),
                        ColorPicker::make('secondary_color')
                            ->label('Cor secundária'),
                    ]),
            ]);
    }
}
