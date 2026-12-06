<?php

namespace App\Actions\Subscriptions;

use App\Models\Subscription;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ReactivateSubscription
{
    public function handle(Subscription $subscription, string $reason): Subscription
    {
        Gate::authorize('reactivate', $subscription);
        $reason = Validator::make(['reason' => trim($reason)], [
            'reason' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
        ], [], ['reason' => 'motivo'])->validate()['reason'];

        $tenant = $subscription->tenant;
        if ($tenant->trashed() || ! $tenant->isActive()) {
            throw ValidationException::withMessages(['reason' => 'A empresa precisa estar ativa para reativar a assinatura.']);
        }

        try {
            return app(TenantContext::class)->run($tenant, fn (): Subscription => DB::transaction(function () use ($subscription, $tenant, $reason): Subscription {
                $record = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
                $now = CarbonImmutable::now('UTC');

                if ($record->canceled_at === null || $now->setTimezone($tenant->timezone)->toDateString() >= $record->ends_on->toDateString()) {
                    throw ValidationException::withMessages(['reason' => 'A assinatura precisa estar cancelada e dentro do prazo original para ser reativada.']);
                }

                DB::table('subscription_reactivations')->insert([
                    'subscription_id' => $record->id,
                    'reactivated_by' => Auth::id(),
                    'reactivated_at' => $now,
                    'reason' => $reason,
                    'previous_canceled_on' => $record->canceled_on->toDateString(),
                    'previous_canceled_at' => $record->canceled_at,
                    'previous_canceled_by' => $record->canceled_by,
                    'previous_cancel_reason' => $record->cancel_reason,
                ]);

                $record->forceFill(['canceled_on' => null, 'canceled_at' => null, 'canceled_by' => null, 'cancel_reason' => null])->saveOrFail();

                return $record;
            }, attempts: 3));
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23P01') {
                throw $exception;
            }

            throw ValidationException::withMessages(['reason' => 'A vigência original se sobrepõe a outra assinatura da empresa.']);
        }
    }
}
