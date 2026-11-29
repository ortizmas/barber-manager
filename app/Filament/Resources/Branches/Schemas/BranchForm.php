<?php

namespace App\Filament\Resources\Branches\Schemas;

use App\Rules\Cnpj;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class BranchForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Vínculo')
                    ->columns(2)
                    ->schema([
                        Select::make('tenant_id')
                            ->label('Empresa')
                            ->relationship('tenant', 'name')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->disabledOn('edit')
                            ->helperText('A empresa não pode ser alterada depois do cadastro.'),
                        Toggle::make('is_active')
                            ->label('Ativa')
                            ->default(true),
                    ]),

                Section::make('Identificação')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nome')
                            ->required()
                            ->maxLength(255)
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule
                                    ->where('tenant_id', $get('tenant_id')),
                            ),
                        TextInput::make('document')
                            ->label('CNPJ')
                            ->maxLength(20)
                            ->rules([new Cnpj])
                            ->helperText('Opcional. Informe um CNPJ válido (com ou sem pontuação).'),
                        TextInput::make('email')
                            ->label('E-mail')
                            ->email()
                            ->maxLength(255),
                        TextInput::make('phone')
                            ->label('Telefone')
                            ->tel()
                            ->maxLength(20),
                    ]),

                Section::make('Endereço')
                    ->columns(3)
                    ->schema([
                        TextInput::make('zip_code')
                            ->label('CEP')
                            ->maxLength(9),
                        TextInput::make('address')
                            ->label('Logradouro')
                            ->maxLength(255)
                            ->columnSpan(2),
                        TextInput::make('number')
                            ->label('Número')
                            ->maxLength(20),
                        TextInput::make('complement')
                            ->label('Complemento')
                            ->maxLength(255),
                        TextInput::make('district')
                            ->label('Bairro')
                            ->maxLength(255),
                        TextInput::make('city')
                            ->label('Cidade')
                            ->maxLength(255),
                        TextInput::make('state')
                            ->label('UF')
                            ->maxLength(2),
                        TextInput::make('country')
                            ->label('País')
                            ->maxLength(2)
                            ->default('BR'),
                    ]),

                Section::make('Operação')
                    ->schema([
                        TextInput::make('timezone')
                            ->label('Fuso horário')
                            ->maxLength(64)
                            ->placeholder('Herdar da empresa'),
                    ]),
            ]);
    }
}
