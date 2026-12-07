<?php

namespace App\Filament\Company\Pages;

use App\Actions\Appointments\BookAppointment;
use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Actions\Appointments\IssueAppointmentConfirmation;
use App\Actions\Appointments\RescheduleAppointment;
use App\Actions\Appointments\ShareConfirmationOnWhatsApp;
use App\Actions\Club\UseClubVisit;
use App\Actions\FinancialEntries\RecordFinancialEntry;
use App\Enums\AppointmentStatus;
use App\Enums\FinancialCategoryType;
use App\Enums\PlanFeature;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\FinancialCategory;
use App\Models\PaymentMethod;
use App\Models\Professional;
use App\Models\Service;
use App\Models\WorkSchedule;
use App\Services\Appointments\ListCalendarAppointments;
use App\Services\Availability\FindAvailableSlots;
use App\Services\Subscriptions\PlanAccess;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;
use UnitEnum;

class AppointmentCalendar extends Page
{
    use WithPagination;

    protected static ?string $slug = 'agenda';

    protected static ?string $title = 'Agenda';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Agendamentos';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.company.pages.appointment-calendar';

    #[Locked]
    public string $mode = 'week';

    #[Locked]
    public string $date;

    #[Locked]
    public array $appliedFilters = [];

    public array $filters = [];

    private array $slotOptionsCache = [];

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', Appointment::class);
    }

    public static function canBook(): bool
    {
        return static::canAccess() && Gate::allows('create', Appointment::class) && Gate::allows('viewAny', WorkSchedule::class);
    }

    public function mount(): void
    {
        $this->date = CarbonImmutable::now($this->timezone)->toDateString();
        $this->calendarFilters->fill(['date' => $this->date]);
    }

    public function calendarFilters(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->columns(['default' => 1, 'sm' => 2, 'xl' => 4])
            ->components([
                DatePicker::make('date')->label('Data de referência')->required()
                    ->format('Y-m-d')->rule('date_format:Y-m-d')->rule('not_regex:/^0000-/'),
                $this->recordSelect('branch_id', 'Unidade', fn () => Branch::withTrashed())->placeholder('Todas'),
                $this->recordSelect('professional_id', 'Profissional', fn () => Professional::query())->placeholder('Todos'),
                Select::make('status')->label('Situação')->options(AppointmentStatus::class)->placeholder('Todas'),
            ]);
    }

    public function applyFilters(): void
    {
        $filters = $this->calendarFilters->getState();
        $this->appliedFilters = Arr::only($filters, ['branch_id', 'professional_id', 'status']);
        $this->setDate($filters['date']);
    }

    public function setMode(string $mode): void
    {
        abort_unless(in_array($mode, ['day', 'week'], true), 422);
        $this->mode = $mode;
        $this->refreshPeriod();
    }

    public function movePeriod(int $direction): void
    {
        abort_unless(in_array($direction, [-1, 1], true), 422);
        $days = $this->mode === 'week' ? 7 : 1;
        $this->setDate($this->periodStart->addDays($days * $direction)->toDateString());
    }

    public function goToToday(): void
    {
        $this->setDate(CarbonImmutable::now($this->timezone)->toDateString());
    }

    #[Computed]
    public function timezone(): string
    {
        return app(TenantContext::class)->get()->timezone;
    }

    #[Computed]
    public function periodStart(): CarbonImmutable
    {
        $date = CarbonImmutable::parse($this->date, $this->timezone)->startOfDay();

        return $this->mode === 'week' ? $date->startOfWeek(CarbonImmutable::MONDAY) : $date;
    }

    #[Computed]
    public function periodEnd(): CarbonImmutable
    {
        return $this->periodStart->addDays($this->mode === 'week' ? 7 : 1)->startOfDay();
    }

    #[Computed]
    public function appointments(): Paginator
    {
        $status = $this->appliedFilters['status'] ?? null;

        return app(ListCalendarAppointments::class)->handle(
            $this->periodStart,
            $this->periodEnd,
            $this->appliedFilters['branch_id'] ?? null,
            $this->appliedFilters['professional_id'] ?? null,
            $status instanceof AppointmentStatus ? $status : AppointmentStatus::tryFrom($status ?? ''),
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('appointmentEmail')
                ->label('Avisos por e-mail')
                ->icon(Heroicon::OutlinedEnvelope)
                ->color('gray')
                ->authorize(fn (): bool => static::canAccess())
                ->fillForm(fn (): array => ['enabled' => Auth::user()->appointment_email_opt_in])
                ->schema([
                    Toggle::make('enabled')
                        ->label('Receber avisos de agendamentos por e-mail')
                        ->helperText('Receba um aviso quando um cliente agendar pelo portal ou confirmar por link.')
                        ->rules(['required', 'boolean']),
                ])
                ->successNotificationTitle('Preferência atualizada')
                ->action(function (array $data): void {
                    Gate::authorize('viewAny', Appointment::class);
                    $user = Auth::user();
                    $user->appointment_email_opt_in = $data['enabled'];
                    $user->saveOrFail();
                }),
            Action::make('book')
                ->label('Novo agendamento')
                ->icon(Heroicon::OutlinedPlus)
                ->authorize(fn (): bool => static::canBook())
                ->fillForm(fn (): array => ['date' => $this->date])
                ->modalHeading('Novo agendamento')
                ->modalSubmitActionLabel('Agendar')
                ->schema(fn (Schema $schema): Schema => $schema->columns(2)->components([
                    $this->appointmentDateField(),
                    $this->appointmentBranchField(),
                    $this->recordSelect('customer_id', 'Cliente', fn () => Customer::query()->where('is_active', true))
                        ->required(),
                    $this->recordSelect('service_id', 'Serviço', fn () => Service::query()->where('is_active', true))
                        ->required()->live()->afterStateUpdated(function (Set $set): void {
                            $set('professional_id', null);
                            $set('starts_at', null);
                        }),
                    $this->appointmentProfessionalField(),
                    $this->appointmentSlotField(),
                ]))
                ->successNotificationTitle('Agendamento criado')
                ->action(fn (array $data) => $this->book($data)),
        ];
    }

    public function transitionAppointmentAction(): Action
    {
        return Action::make('transitionAppointment')
            ->record(fn (array $arguments): ?Appointment => $this->appointmentFromArguments($arguments))
            ->authorize(fn (?Appointment $record, array $arguments): bool => $record !== null
                && Gate::allows('update', $record)
                && $this->transitionTarget($arguments)?->calendarActionLabel() !== null)
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): ?string => $this->transitionTarget($arguments)?->calendarActionLabel())
            ->modalSubmitActionLabel('Confirmar')
            ->action(function (Appointment $record, array $arguments): void {
                try {
                    $target = $this->transitionTarget($arguments);
                    abort_unless($target?->calendarActionLabel() !== null, 422);

                    app(ChangeAppointmentStatus::class)->handle($record, $target);
                    Notification::make()->success()->title('Situação atualizada')->send();
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title($exception->errors()['status'][0])->send();
                }

                $this->refreshPeriod();
            });
    }

    public function confirmationLinkAction(): Action
    {
        return Action::make('confirmationLink')
            ->record(fn (array $arguments): ?Appointment => $this->appointmentFromArguments($arguments))
            ->authorize(fn (?Appointment $record): bool => $record !== null && Gate::allows('update', $record)
                && $record->canConfirm(CarbonImmutable::now('UTC')))
            ->modalHeading('Link de confirmação')
            ->modalDescription('Compartilhe o link com o cliente. Se ele autorizou o contato, abra o WhatsApp e envie a mensagem por lá. Gerar outro link invalida o anterior.')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Fechar')
            ->extraModalFooterActions(function (Action $action, ?Appointment $record): array {
                $url = $record === null ? null : app(ShareConfirmationOnWhatsApp::class)
                    ->url($record, $action->getRawData()['link'] ?? null);

                return $url === null ? [] : [
                    Action::make('openWhatsApp')->label('Abrir no WhatsApp')
                        ->url($url, shouldOpenInNewTab: true)
                        ->extraAttributes(['rel' => 'noopener noreferrer', 'referrerpolicy' => 'no-referrer']),
                ];
            })
            ->schema([
                TextInput::make('link')->label('Link para o cliente')->readOnly()->dehydrated(false)->copyable(copyMessage: 'Link copiado'),
            ])
            ->mountUsing(function (Action $action, Schema $schema, Appointment $record): void {
                try {
                    $schema->fill(['link' => app(IssueAppointmentConfirmation::class)->handle($record)]);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title($exception->errors()['status'][0])->send();
                    $action->halt();
                }
            });
    }

    public function cancelAppointmentAction(): Action
    {
        return Action::make('cancelAppointment')
            ->record(fn (array $arguments): ?Appointment => $this->appointmentFromArguments($arguments))
            ->authorize(fn (?Appointment $record): bool => $record !== null && Gate::allows('update', $record))
            ->modalHeading('Cancelar agendamento')
            ->modalDescription('O horário será liberado na agenda.')
            ->modalSubmitActionLabel('Cancelar agendamento')
            ->color('danger')
            ->schema([
                Textarea::make('reason')->label('Motivo do cancelamento')->required()->maxLength(255),
            ])
            ->successNotificationTitle('Agendamento cancelado')
            ->action(function (Appointment $record, array $data): void {
                try {
                    app(ChangeAppointmentStatus::class)->cancel($record, $data['reason']);
                } catch (ValidationException $exception) {
                    $this->throwFormErrors($exception, 'reason');
                }

                $this->refreshPeriod();
            });
    }

    public function rescheduleAppointmentAction(): Action
    {
        return Action::make('rescheduleAppointment')
            ->record(fn (array $arguments): ?Appointment => $this->appointmentFromArguments($arguments))
            ->authorize(fn (?Appointment $record): bool => $record !== null
                && Gate::allows('update', $record) && Gate::allows('viewAny', WorkSchedule::class))
            ->modalHeading('Reagendar atendimento')
            ->modalSubmitActionLabel('Salvar novo horário')
            ->fillForm(fn (Appointment $record): array => [
                'date' => $record->starts_at->setTimezone($this->timezone)->toDateString(),
                'branch_id' => $record->branch_id,
                'professional_id' => $record->professional_id,
            ])
            ->schema(fn (Schema $schema, Appointment $record): Schema => $schema->columns(2)->components([
                $this->appointmentDateField(),
                $this->appointmentBranchField(),
                $this->appointmentProfessionalField($record),
                $this->appointmentSlotField($record),
            ]))
            ->successNotificationTitle('Agendamento reagendado')
            ->action(function (Appointment $record, array $data): void {
                try {
                    $appointment = app(RescheduleAppointment::class)->handle(
                        $record,
                        $data['branch_id'],
                        $data['professional_id'],
                        CarbonImmutable::parse($data['starts_at']),
                    );
                } catch (ValidationException $exception) {
                    $this->throwFormErrors($exception, 'starts_at');
                }

                $this->setDate($appointment->starts_at->setTimezone($this->timezone)->toDateString());
            });
    }

    public function recordPaymentAction(): Action
    {
        return Action::make('recordPayment')
            ->record(fn (array $arguments): ?Appointment => $this->appointmentFromArguments($arguments))
            ->authorize(fn (?Appointment $record) => $record !== null && Gate::allows('pay', $record))
            ->modalHeading('Registrar pagamento')
            ->modalDescription(fn (Appointment $record): string => 'Valor do atendimento: '.Number::currency($record->price, in: $record->currency, locale: 'pt_BR'))
            ->modalSubmitActionLabel('Confirmar recebimento')
            ->schema([
                $this->recordSelect('financial_category_id', 'Categoria de receita', fn () => FinancialCategory::query()
                    ->where('is_active', true)->where('type', FinancialCategoryType::Income->value))->required(),
                $this->recordSelect('payment_method_id', 'Método de pagamento', fn () => PaymentMethod::query()
                    ->where('is_active', true))->required(),
                TextInput::make('coupon_code')->label('Cupom')->maxLength(Coupon::CODE_LENGTH)
                    ->visible(fn (): bool => app(PlanAccess::class)->allows(PlanFeature::Loyalty)),
            ])
            ->successNotificationTitle('Pagamento registrado')
            ->action(function (Appointment $record, array $data): void {
                try {
                    app(RecordFinancialEntry::class)->forAppointment($record, $data);
                } catch (ValidationException $exception) {
                    $path = $this->getMountedActionSchema()->getStatePath();
                    $errors = collect($exception->errors())
                        ->mapWithKeys(fn (array $messages, string $field) => [$path.'.'.str_replace('data.', '', $field) => $messages]);

                    throw ValidationException::withMessages($errors->all());
                }

                $this->refreshPeriod();
            });
    }

    public function useClubVisitAction(): Action
    {
        return Action::make('useClubVisit')
            ->record(fn (array $arguments): ?Appointment => $this->appointmentFromArguments($arguments))
            ->authorize(fn (?Appointment $record): bool => $record !== null && Gate::allows('pay', $record)
                && app(PlanAccess::class)->allows(PlanFeature::Loyalty))
            ->requiresConfirmation()
            ->modalHeading('Usar atendimento do clube')
            ->modalDescription('Confirme para consumir um atendimento do ciclo do cliente.')
            ->modalSubmitActionLabel('Confirmar uso')
            ->successNotificationTitle('Atendimento registrado no clube')
            ->action(function (Appointment $record, Action $action): void {
                try {
                    app(UseClubVisit::class)->handle($record);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Atendimento indisponível no clube')
                        ->body($exception->validator->errors()->first())->send();
                    $action->halt();
                }

                $this->refreshPeriod();
            });
    }

    private function appointmentFromArguments(array $arguments): ?Appointment
    {
        $id = filter_var($arguments['appointment'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? null : Appointment::query()->find($id);
    }

    private function transitionTarget(array $arguments): ?AppointmentStatus
    {
        $status = $arguments['status'] ?? null;

        return is_string($status) ? AppointmentStatus::tryFrom($status) : null;
    }

    private function setDate(string $date): void
    {
        $this->date = $date;
        $this->filters['date'] = $date;
        $this->refreshPeriod();
    }

    private function refreshPeriod(): void
    {
        unset($this->periodStart, $this->periodEnd, $this->appointments);
        $this->resetPage();
    }

    private function recordSelect(string $name, string $label, \Closure $query): Select
    {
        return Select::make($name)
            ->label($label)
            ->searchable()
            ->options(fn (Get $get): array => $query($get)->orderBy('name')->limit(30)->pluck('name', 'id')->all())
            ->getSearchResultsUsing(fn (string $search, Get $get): array => $query($get)
                ->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->pluck('name', 'id')->all())
            ->getOptionLabelUsing(fn ($value, Get $get): ?string => filter_var($value, FILTER_VALIDATE_INT) !== false
                ? $query($get)->whereKey($value)->value('name')
                : null);
    }

    private function appointmentDateField(): DatePicker
    {
        return DatePicker::make('date')->label('Data')->required()->live()
            ->format('Y-m-d')->rule('date_format:Y-m-d')->rule('not_regex:/^0000-/')
            ->afterStateUpdated(fn (Set $set) => $set('starts_at', null));
    }

    private function appointmentBranchField(): Select
    {
        return $this->recordSelect('branch_id', 'Unidade', fn () => Branch::query()->where('is_active', true))
            ->required()->live()->afterStateUpdated(fn (Set $set) => $set('starts_at', null));
    }

    private function appointmentProfessionalField(?Appointment $rescheduling = null): Select
    {
        return $this->recordSelect('professional_id', 'Profissional', fn (Get $get) => Professional::query()
            ->where('is_active', true)
            ->whereHas('services', fn (Builder $query) => $query
                ->whereKey($rescheduling?->service_id ?? (int) $get('service_id'))->where('services.is_active', true)))
            ->required()->live()->afterStateUpdated(fn (Set $set) => $set('starts_at', null));
    }

    private function appointmentSlotField(?Appointment $rescheduling = null): Select
    {
        return Select::make('starts_at')->label('Horário')
            ->required()
            ->options(fn (Get $get): array => $this->slotOptions($get, $rescheduling))
            ->placeholder(fn (Get $get): string => match (true) {
                ! $this->canFindSlots($get, $rescheduling) => 'Preencha os dados do agendamento para consultar horários',
                $this->slotOptions($get, $rescheduling) === [] => 'Nenhum horário disponível',
                default => 'Selecione um horário disponível',
            })
            ->validationMessages(['in' => 'Este horário não está mais disponível. Selecione outro horário.']);
    }

    private function canFindSlots(Get $get, ?Appointment $rescheduling): bool
    {
        $date = $get('date');

        return filled($get('branch_id')) && filled($rescheduling?->service_id ?? $get('service_id')) && filled($get('professional_id'))
            && is_string($date) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date)
            && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }

    private function slotOptions(Get $get, ?Appointment $rescheduling): array
    {
        if (! $this->canFindSlots($get, $rescheduling)) {
            return [];
        }

        $branchId = (int) $get('branch_id');
        $serviceId = $rescheduling?->service_id ?? (int) $get('service_id');
        $date = $get('date');
        $professionalId = (int) $get('professional_id');
        $key = implode(':', [$branchId, $serviceId, $date, $professionalId, $rescheduling?->id]);

        return $this->slotOptionsCache[$key] ??= collect(app(FindAvailableSlots::class)
            ->handle($branchId, $serviceId, $date, $professionalId, $rescheduling))
            ->reject(fn (array $slot): bool => $rescheduling?->matchesReservationSlot($branchId, $professionalId, $slot['starts_at']) === true)
            ->mapWithKeys(fn (array $slot): array => [
                $slot['starts_at']->toIso8601String() => $slot['starts_at']->setTimezone($this->timezone)->format('H:i P'),
            ])->all();
    }

    private function book(array $data): void
    {
        try {
            $appointment = app(BookAppointment::class)->handle(
                $data['branch_id'],
                $data['customer_id'],
                $data['professional_id'],
                $data['service_id'],
                CarbonImmutable::parse($data['starts_at']),
            );
        } catch (ValidationException $exception) {
            $this->throwFormErrors($exception);
        }

        $this->setDate($appointment->starts_at->setTimezone($this->timezone)->toDateString());
    }

    private function throwFormErrors(ValidationException $exception, ?string $statusField = null): never
    {
        $statePath = $this->getMountedActionSchema()->getStatePath();

        throw ValidationException::withMessages(collect($exception->errors())
            ->mapWithKeys(fn (array $errors, string $field): array => [
                $statePath.'.'.($field === 'status' && $statusField !== null ? $statusField : $field) => $errors,
            ])->all());
    }
}
