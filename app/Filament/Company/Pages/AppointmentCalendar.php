<?php

namespace App\Filament\Company\Pages;

use App\Actions\Appointments\BookAppointment;
use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\Service;
use App\Models\WorkSchedule;
use App\Services\Appointments\ListCalendarAppointments;
use App\Services\Availability\FindAvailableSlots;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class AppointmentCalendar extends Page
{
    use WithPagination;

    protected static ?string $slug = 'agenda';

    protected static ?string $title = 'Agenda';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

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
            Action::make('book')
                ->label('Novo agendamento')
                ->icon(Heroicon::OutlinedPlus)
                ->authorize(fn (): bool => Gate::allows('create', Appointment::class) && Gate::allows('viewAny', WorkSchedule::class))
                ->fillForm(fn (): array => ['date' => $this->date])
                ->modalHeading('Novo agendamento')
                ->modalSubmitActionLabel('Agendar')
                ->schema(fn (Schema $schema): Schema => $schema->columns(2)->components([
                    DatePicker::make('date')->label('Data')->required()->live()
                        ->format('Y-m-d')->rule('date_format:Y-m-d')->rule('not_regex:/^0000-/')
                        ->afterStateUpdated(fn (Set $set) => $set('starts_at', null)),
                    $this->recordSelect('branch_id', 'Unidade', fn () => Branch::query()->where('is_active', true))
                        ->required()->live()->afterStateUpdated(fn (Set $set) => $set('starts_at', null)),
                    $this->recordSelect('customer_id', 'Cliente', fn () => Customer::query()->where('is_active', true))
                        ->required(),
                    $this->recordSelect('service_id', 'Serviço', fn () => Service::query()->where('is_active', true))
                        ->required()->live()->afterStateUpdated(function (Set $set): void {
                            $set('professional_id', null);
                            $set('starts_at', null);
                        }),
                    $this->recordSelect('professional_id', 'Profissional', fn (Get $get) => Professional::query()
                        ->where('is_active', true)
                        ->whereHas('services', fn (Builder $query) => $query->whereKey((int) $get('service_id'))->where('services.is_active', true)))
                        ->required()->live()->afterStateUpdated(fn (Set $set) => $set('starts_at', null)),
                    Select::make('starts_at')->label('Horário')
                        ->required()
                        ->options(fn (Get $get): array => $this->slotOptions($get))
                        ->placeholder(fn (Get $get): string => match (true) {
                            ! $this->canFindSlots($get) => 'Selecione a data, a unidade, o serviço e o profissional',
                            $this->slotOptions($get) === [] => 'Nenhum horário disponível',
                            default => 'Selecione um horário disponível',
                        })
                        ->validationMessages(['in' => 'Este horário não está mais disponível. Selecione outro horário.']),
                ]))
                ->successNotificationTitle('Agendamento criado')
                ->action(fn (array $data) => $this->book($data)),
        ];
    }

    public function transitionAppointmentAction(): Action
    {
        return Action::make('transitionAppointment')
            ->record(function (array $arguments): ?Appointment {
                $id = filter_var($arguments['appointment'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

                return $id === false ? null : Appointment::query()->find($id);
            })
            ->authorize(fn (?Appointment $record, array $arguments): bool => $record !== null
                && Gate::allows('update', $record)
                && $this->attendanceTarget($arguments)?->attendanceActionLabel() !== null)
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): ?string => $this->attendanceTarget($arguments)?->attendanceActionLabel())
            ->modalSubmitActionLabel('Confirmar')
            ->action(function (Appointment $record, array $arguments): void {
                try {
                    $target = $this->attendanceTarget($arguments);
                    abort_unless($target?->attendanceActionLabel() !== null, 422);

                    app(ChangeAppointmentStatus::class)->handle($record, $target);
                    Notification::make()->success()->title('Situação atualizada')->send();
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title($exception->errors()['status'][0])->send();
                }

                $this->refreshPeriod();
            });
    }

    private function attendanceTarget(array $arguments): ?AppointmentStatus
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

    private function canFindSlots(Get $get): bool
    {
        $date = $get('date');

        return filled($get('branch_id')) && filled($get('service_id')) && filled($get('professional_id'))
            && is_string($date) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date)
            && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }

    private function slotOptions(Get $get): array
    {
        if (! $this->canFindSlots($get)) {
            return [];
        }

        $selection = [(int) $get('branch_id'), (int) $get('service_id'), $get('date'), (int) $get('professional_id')];
        $key = implode(':', $selection);

        return $this->slotOptionsCache[$key] ??= collect(app(FindAvailableSlots::class)->handle(...$selection))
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
            $statePath = $this->getMountedActionSchema()->getStatePath();

            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $errors, string $field): array => ["{$statePath}.{$field}" => $errors])
                ->all());
        }

        $this->setDate($appointment->starts_at->setTimezone($this->timezone)->toDateString());
    }
}
