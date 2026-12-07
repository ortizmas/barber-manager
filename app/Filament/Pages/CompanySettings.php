<?php

namespace App\Filament\Pages;

use App\Actions\Tenants\UpdateTenant;
use App\Models\Tenant;
use App\Rules\Cnpj;
use App\Support\Documents\Cnpj as CnpjDocument;
use App\Support\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

class CompanySettings extends EditTenantProfile
{
    protected static ?string $slug = 'configuracoes';

    private const EDITABLE_ATTRIBUTES = [
        'name', 'document', 'email', 'phone', 'timezone', 'currency', 'primary_color', 'secondary_color', 'public_booking_enabled', 'privacy_contact_email', 'public_booking_confirmation_minutes',
    ];

    public static function getLabel(): string
    {
        return 'Configurações da empresa';
    }

    public static function canView(Model $tenant): bool
    {
        return $tenant instanceof Tenant && Gate::allows('manageSettings', $tenant);
    }

    public function mount(): void
    {
        $tenant = app(TenantContext::class)->get();

        abort_unless($tenant?->is(Filament::getTenant()), 404);

        parent::mount();
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return Arr::only($data, self::EDITABLE_ATTRIBUTES);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        Gate::authorize('manageSettings', $record);

        return app(UpdateTenant::class)->handle($record, Arr::only($data, self::EDITABLE_ATTRIBUTES));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identificação')
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label('Nome')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('document')
                        ->label('CNPJ')
                        ->maxLength(32)
                        ->rules([new Cnpj])
                        ->mutateStateForValidationUsing(fn ($state) => is_string($state) && CnpjDocument::isValid($state)
                            ? CnpjDocument::normalize($state)
                            : $state)
                        ->unique(ignoreRecord: true),
                    TextInput::make('email')
                        ->label('E-mail')
                        ->email()
                        ->maxLength(255),
                    TextInput::make('phone')
                        ->label('Telefone')
                        ->tel()
                        ->maxLength(20),
                ]),
            Section::make('Preferências')
                ->columns(2)
                ->schema([
                    TextInput::make('timezone')
                        ->label('Fuso horário')
                        ->required()
                        ->maxLength(64)
                        ->rule('timezone'),
                    TextInput::make('currency')
                        ->label('Moeda')
                        ->required()
                        ->regex('/^[A-Za-z]{3}$/')
                        ->helperText('Informe um código de três letras, como BRL.'),
                ]),
            Section::make('Agendamento público')
                ->schema([
                    TextInput::make('privacy_contact_email')
                        ->label('E-mail público de privacidade')
                        ->email()
                        ->maxLength(255)
                        ->helperText('Use um endereço que a barbearia possa publicar para receber pedidos sobre dados pessoais.'),
                    TextInput::make('public_booking_confirmation_minutes')
                        ->label('Prazo para confirmar')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(Tenant::MAX_CONFIRMATION_MINUTES)
                        ->suffix('minutos')
                        ->helperText('Aplica-se a novas reservas do portal. Deixe em branco para aplicar o prazo padrão de 120 minutos.'),
                    Toggle::make('public_booking_enabled')
                        ->label('Habilitar reservas pelo portal')
                        ->helperText(fn (): string => route('public-booking.show', ['tenant' => Filament::getTenant()]))
                        ->hintAction(Action::make('openBookingPortal')
                            ->label('Abrir portal')
                            ->url(fn (): string => route('public-booking.show', ['tenant' => Filament::getTenant()]), shouldOpenInNewTab: true)
                            ->visible(fn (): bool => Filament::getTenant()->public_booking_enabled)),
                ]),
            Section::make('Identidade visual')
                ->columns(2)
                ->schema([
                    ColorPicker::make('primary_color')
                        ->label('Cor primária')
                        ->regex('/^#[0-9a-f]{6}$/i'),
                    ColorPicker::make('secondary_color')
                        ->label('Cor secundária')
                        ->regex('/^#[0-9a-f]{6}$/i'),
                ]),
        ]);
    }
}
