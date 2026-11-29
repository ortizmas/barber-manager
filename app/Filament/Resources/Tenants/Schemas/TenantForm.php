<?php

namespace App\Filament\Resources\Tenants\Schemas;

use App\Enums\TenantStatus;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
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
                            ->label('CNPJ / documento')
                            ->maxLength(32),
                        TextInput::make('email')
                            ->label('E-mail')
                            ->email()
                            ->maxLength(255),
                        TextInput::make('phone')
                            ->label('Telefone')
                            ->tel()
                            ->maxLength(32),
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
                            ->maxLength(64),
                        TextInput::make('currency')
                            ->label('Moeda')
                            ->required()
                            ->default('BRL')
                            ->maxLength(3),
                        DateTimePicker::make('trial_ends_at')
                            ->label('Fim do período de teste')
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
