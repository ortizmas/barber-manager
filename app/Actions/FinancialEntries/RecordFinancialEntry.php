<?php

namespace App\Actions\FinancialEntries;

use App\Actions\Commissions\AccrueAppointmentCommission;
use App\Actions\Coupons\ApplyCoupon;
use App\Actions\Loyalty\CreditLoyaltyPoints;
use App\Enums\FinancialCategoryType;
use App\Enums\PaymentMethodType;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Commission;
use App\Models\FinancialCategory;
use App\Models\FinancialEntry;
use App\Models\FinancialObligation;
use App\Models\PaymentMethod;
use App\Support\FinancialAmount;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class RecordFinancialEntry
{
    public function handle(array $data, string $requestId, bool $requireOpenCashSession = false): FinancialEntry
    {
        return $this->record($data, $requestId, requireOpenCashSession: $requireOpenCashSession);
    }

    public function forObligation(FinancialObligation $obligation, array $payment): FinancialEntry
    {
        Gate::authorize('update', $obligation);

        return $this->record([
            'branch_id' => $obligation->branch_id,
            'financial_category_id' => $obligation->financial_category_id,
            'type' => $obligation->type,
            'description' => $obligation->description,
            'amount' => $obligation->amount,
            'payment_method_id' => $payment['payment_method_id'] ?? null,
            'occurred_on' => $payment['occurred_on'] ?? null,
        ], Uuid::uuid5(Uuid::NAMESPACE_OID, 'financial-obligation:'.$obligation->request_id)->toString(), $obligation->currency);
    }

    public function forAppointment(Appointment $appointment, array $payment): FinancialEntry
    {
        Gate::authorize('pay', $appointment);

        return DB::transaction(function () use ($appointment, $payment): FinancialEntry {
            $record = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);

            if (! $record->canReceivePayment() || $record->payment()->exists() || $record->clubVisit()->exists()) {
                throw ValidationException::withMessages([
                    'data.payment_method_id' => 'Somente atendimentos concluídos, com valor positivo e ainda não pagos podem receber pagamento.',
                ]);
            }

            $tenant = app(TenantContext::class)->get();
            $date = CarbonImmutable::now($tenant->timezone)->toDateString();
            $coupon = app(ApplyCoupon::class);
            $quote = $coupon->quote(ApplyCoupon::validateCode($payment['coupon_code'] ?? null), $record->price, $record->currency, $date);

            $entry = $this->record([
                'branch_id' => $record->branch_id,
                'financial_category_id' => $payment['financial_category_id'] ?? null,
                'type' => FinancialCategoryType::Income,
                'description' => 'Pagamento do atendimento #'.$record->id,
                'amount' => $quote['net'] ?? $record->price,
                'payment_method_id' => $payment['payment_method_id'] ?? null,
                'occurred_on' => $date,
            ], Uuid::uuid5(Uuid::NAMESPACE_OID, 'appointment-payment:'.$record->id)->toString(), $record->currency, $record);

            $coupon->record($quote, $entry);
            app(AccrueAppointmentCommission::class)->handle($record, $entry);
            app(CreditLoyaltyPoints::class)->handle($entry);

            return $entry;
        });
    }

    public function forCommission(Commission $commission, array $payment): FinancialEntry
    {
        Gate::authorize('pay', $commission);

        return DB::transaction(function () use ($commission, $payment): FinancialEntry {
            $record = Commission::query()->lockForUpdate()->findOrFail($commission->id);

            if ($record->payment()->exists()) {
                throw ValidationException::withMessages(['data.payment_method_id' => 'Esta comissão já foi paga.']);
            }

            $tenant = app(TenantContext::class)->get();
            $source = $record->financialEntry()->firstOrFail();

            return $this->record([
                'branch_id' => $source->branch_id,
                'financial_category_id' => $payment['financial_category_id'] ?? null,
                'type' => FinancialCategoryType::Expense,
                'description' => 'Pagamento da comissão #'.$record->id,
                'amount' => $record->amount,
                'payment_method_id' => $payment['payment_method_id'] ?? null,
                'occurred_on' => CarbonImmutable::now($tenant->timezone)->toDateString(),
            ], Uuid::uuid5(Uuid::NAMESPACE_OID, 'commission-payment:'.$record->id)->toString(), $record->currency, commission: $record);
        });
    }

    private function record(
        array $data,
        string $requestId,
        ?string $currency = null,
        ?Appointment $appointment = null,
        ?Commission $commission = null,
        bool $requireOpenCashSession = false,
    ): FinancialEntry {
        if ($appointment === null) {
            Gate::authorize('create', FinancialEntry::class);
        }
        $tenant = app(TenantContext::class)->get();
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();

        $data['amount'] = FinancialAmount::normalize($data['amount'] ?? null);

        $data['description'] = is_string($data['description'] ?? null) ? trim($data['description']) : ($data['description'] ?? null);

        $validated = Validator::make(['data' => $data, 'request_id' => $requestId, 'currency' => $currency], [
            'data.branch_id' => ['required', 'integer', 'min:1'],
            'data.financial_category_id' => ['required', 'integer', 'min:1'],
            'data.payment_method_id' => ['required', 'integer', 'min:1'],
            'data.type' => ['required', Rule::enum(FinancialCategoryType::class)],
            'data.description' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
            'data.amount' => FinancialAmount::RULES,
            'data.occurred_on' => ['bail', 'required', 'date_format:Y-m-d', 'not_regex:/^0000-/', 'before_or_equal:'.$today],
            'request_id' => ['required', 'uuid'],
            'currency' => ['nullable', 'regex:/^[A-Z]{3}$/'],
        ], [
            'data.amount.regex' => 'Informe um valor positivo com até duas casas decimais.',
        ], [
            'data.branch_id' => 'unidade',
            'data.financial_category_id' => 'categoria',
            'data.payment_method_id' => 'método de pagamento',
            'data.type' => 'tipo',
            'data.description' => 'descrição',
            'data.amount' => 'valor',
            'data.occurred_on' => 'data da movimentação',
        ])->validate()['data'];

        $type = $validated['type'] instanceof FinancialCategoryType
            ? $validated['type'] : FinancialCategoryType::from($validated['type']);
        $attributes = [
            'branch_id' => (int) $validated['branch_id'],
            'financial_category_id' => (int) $validated['financial_category_id'],
            'payment_method_id' => (int) $validated['payment_method_id'],
            'type' => $type,
            'description' => $validated['description'],
            'amount' => FinancialAmount::decimal($validated['amount']),
            'occurred_on' => $validated['occurred_on'],
            'created_by' => Auth::id(),
            'appointment_id' => $appointment?->id,
            'commission_id' => $commission?->id,
        ];

        $requiresCashSession = $requireOpenCashSession || $appointment !== null || $commission !== null;
        $historicalCategory = $currency !== null && ! $requiresCashSession;

        return DB::transaction(function () use ($requestId, $attributes, $tenant, $currency, $today, $requiresCashSession, $historicalCategory): FinancialEntry {
            $key = ['request_id' => strtolower($requestId)];
            $entry = FinancialEntry::query()->where($key)->first();

            if ($entry === null) {
                $method = $this->validateReferences($attributes, $currency !== null, $historicalCategory);
                $entryCurrency = $currency ?? $tenant->currency;
                $sessionId = $method->type === PaymentMethodType::Cash && $attributes['occurred_on'] === $today
                    ? CashSession::query()->where('branch_id', $attributes['branch_id'])->where('currency', $entryCurrency)
                        ->whereNull('closed_at')->value('id')
                    : null;

                if ($requiresCashSession && $method->type === PaymentMethodType::Cash && $sessionId === null) {
                    throw ValidationException::withMessages([
                        'data.payment_method_id' => 'Abra um caixa na unidade e na moeda da movimentação para usar dinheiro.',
                    ]);
                }

                $entry = FinancialEntry::query()->createOrFirst($key, $attributes + [
                    'currency' => $entryCurrency, 'cash_session_id' => $sessionId,
                ]);
            }

            if ($entry->fill($attributes)->isDirty() || ($currency !== null && $entry->currency !== $currency)) {
                throw ValidationException::withMessages([
                    'data.description' => 'Esta solicitação já gerou outro lançamento. Abra um novo formulário.',
                ]);
            }

            return $entry;
        });
    }

    private function validateReferences(array $attributes, bool $historicalBranch, bool $historicalCategory): PaymentMethod
    {
        $references = [
            'branch_id' => $historicalBranch ? Branch::withTrashed() : Branch::query()->where('is_active', true),
        ];

        if (! $historicalCategory) {
            $references['financial_category_id'] = FinancialCategory::query()
                ->where('type', $attributes['type']->value)->where('is_active', true);
        }

        foreach ($references as $field => $query) {
            if ($query->sharedLock()->find($attributes[$field]) === null) {
                throw ValidationException::withMessages([
                    'data.'.$field => 'Selecione uma opção ativa e compatível desta empresa.',
                ]);
            }
        }

        $method = PaymentMethod::query()->where('is_active', true)->sharedLock()->find($attributes['payment_method_id']);

        return $method ?? throw ValidationException::withMessages([
            'data.payment_method_id' => 'Selecione uma opção ativa e compatível desta empresa.',
        ]);
    }
}
