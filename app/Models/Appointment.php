<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['branch_id', 'customer_id', 'professional_id', 'service_id', 'starts_at', 'ends_at', 'status', 'price', 'currency'])]
class Appointment extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'status' => AppointmentStatus::Scheduled->value,
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'status' => AppointmentStatus::class,
            'price' => 'decimal:2',
        ];
    }

    #[Scope]
    protected function occupying(Builder $query): void
    {
        $query->whereIn('status', AppointmentStatus::occupyingValues());
    }

    public function canChangeAttendanceStatus(AppointmentStatus $target, CarbonImmutable $at): bool
    {
        return in_array($target, $this->status->attendanceTransitions(), true)
            && ($target !== AppointmentStatus::NoShow || $at >= $this->starts_at);
    }

    public function canChangeReservation(): bool
    {
        return in_array($this->status, [AppointmentStatus::Scheduled, AppointmentStatus::Confirmed], true);
    }

    public function matchesReservationSlot(int $branchId, int $professionalId, CarbonImmutable $startsAt): bool
    {
        return $this->branch_id === $branchId && $this->professional_id === $professionalId && $this->starts_at->equalTo($startsAt);
    }

    /** @return HasMany<AppointmentReschedule, $this> */
    public function reschedules(): HasMany
    {
        return $this->hasMany(AppointmentReschedule::class);
    }

    /** @return HasMany<AppointmentStatusChange, $this> */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(AppointmentStatusChange::class);
    }

    public function fromDateTime($value)
    {
        return empty($value) ? $value : $this->asDateTime($value)->avoidMutation()->utc()->format($this->getDateFormat());
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Professional, $this> */
    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
