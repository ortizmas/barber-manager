<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['branch_id', 'customer_id', 'professional_id', 'service_id', 'starts_at', 'ends_at', 'status', 'price', 'currency', 'public_booking_confirmation_due_at', 'public_booking_contact_key'])]
#[Hidden(['confirmation_token_hash', 'confirmation_expires_at', 'public_booking_contact_key'])]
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
            'confirmation_expires_at' => 'immutable_datetime',
            'public_booking_confirmation_due_at' => 'immutable_datetime',
            'reminder_sent_at' => 'immutable_datetime',
        ];
    }

    #[Scope]
    protected function occupying(Builder $query): void
    {
        $query->whereIn('status', AppointmentStatus::occupyingValues());
    }

    #[Scope]
    protected function awaitingVisit(Builder $query): void
    {
        $query->whereIn('appointments.status', [AppointmentStatus::Scheduled, AppointmentStatus::Confirmed]);
    }

    #[Scope]
    protected function expiredReservationsAt(Builder $query, CarbonImmutable $at): void
    {
        $query->where('appointments.status', AppointmentStatus::Scheduled)
            ->where('appointments.public_booking_confirmation_due_at', '<=', $at);
    }

    #[Scope]
    protected function withoutExpiredReservationsAt(Builder $query, CarbonImmutable $at): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('appointments.status', '!=', AppointmentStatus::Scheduled)
            ->orWhereNull('appointments.public_booking_confirmation_due_at')
            ->orWhere('appointments.public_booking_confirmation_due_at', '>', $at));
    }

    public function hasExpiredReservationAt(CarbonImmutable $at): bool
    {
        return $this->status === AppointmentStatus::Scheduled
            && $this->public_booking_confirmation_due_at !== null
            && $this->public_booking_confirmation_due_at <= $at;
    }

    public function canChangeAttendanceStatus(AppointmentStatus $target, CarbonImmutable $at): bool
    {
        return ! $this->hasExpiredReservationAt($at) && in_array($target, $this->status->attendanceTransitions(), true)
            && ($target !== AppointmentStatus::NoShow || $at >= $this->starts_at);
    }

    public function clubVisit(): HasOne
    {
        return $this->hasOne(ClubVisit::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(FinancialEntry::class);
    }

    public function canReceivePayment(): bool
    {
        return $this->status === AppointmentStatus::Completed && $this->price !== '0.00';
    }

    public function canConfirm(CarbonImmutable $at): bool
    {
        return $this->status === AppointmentStatus::Scheduled
            && $at < $this->starts_at
            && ! $this->hasExpiredReservationAt($at);
    }

    public function acceptsConfirmationToken(string $token, CarbonImmutable $at): bool
    {
        return ($this->canConfirm($at) || $this->status === AppointmentStatus::Confirmed)
            && $at < $this->starts_at
            && $this->confirmation_expires_at !== null
            && $at < $this->confirmation_expires_at
            && $this->confirmation_token_hash !== null
            && hash_equals($this->confirmation_token_hash, hash('sha256', $token));
    }

    public function canChangeReservation(?CarbonImmutable $at = null): bool
    {
        return in_array($this->status, [AppointmentStatus::Scheduled, AppointmentStatus::Confirmed], true)
            && ! $this->hasExpiredReservationAt($at ?? CarbonImmutable::now('UTC'));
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
