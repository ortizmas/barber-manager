<?php

namespace App\Services\Subscriptions;

use App\Enums\PlanFeature;
use App\Enums\PlanLimit;
use App\Models\Plan;
use App\Models\Professional;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlanAccess
{
    public function allows(PlanFeature $feature, ?Tenant $tenant = null): bool
    {
        $tenant ??= app(TenantContext::class)->get();
        if ($tenant === null) {
            return false;
        }

        $request = request();
        $key = self::class.':'.$tenant->id;

        if ($request->route() === null) {
            $plan = $this->plan($tenant);
        } else {
            if (! $request->attributes->has($key)) {
                $request->attributes->set($key, $this->plan($tenant));
            }

            $plan = $request->attributes->get($key);
        }

        return ! in_array($feature->value, $plan?->disabled_features ?? [], true);
    }

    public function createWithinLimit(Tenant $tenant, PlanLimit $resource, string $field, Closure $save): mixed
    {
        return DB::transaction(function () use ($tenant, $resource, $field, $save): mixed {
            DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                "plan-quota:{$tenant->id}:{$resource->value}",
            ]);

            $limit = $this->plan($tenant)?->getAttribute($resource->value);
            if ($limit !== null && $this->usage($tenant, $resource) >= $limit) {
                throw ValidationException::withMessages([
                    $field => "O limite do plano para {$resource->label()} é {$limit}.",
                ]);
            }

            return $save();
        });
    }

    private function usage(Tenant $tenant, PlanLimit $resource): int
    {
        return app(TenantContext::class)->run($tenant, fn (): int => match ($resource) {
            PlanLimit::Branches => $tenant->branches()->withTrashed()->count(),
            PlanLimit::Professionals => Professional::query()->count(),
            PlanLimit::Users => $tenant->users()->count(),
        });
    }

    private function plan(Tenant $tenant): ?Plan
    {
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();

        return app(TenantContext::class)->run($tenant, fn (): ?Plan => Subscription::query()
            ->where('starts_on', '<=', $today)
            ->where(fn ($query) => $query->whereNull('canceled_on')->orWhereColumn('canceled_on', '>=', 'starts_on'))
            ->orderByRaw('(canceled_at IS NULL AND ends_on > ?) DESC', [$today])
            ->orderByDesc('starts_on')->orderByDesc('id')
            ->with('plan')->first()?->plan);
    }
}
