<?php

namespace App\Services\Support;

use App\Models\SupportSession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionBilling;
use App\Services\Subscriptions\TenantTrial;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CompanySupport
{
    public const SESSION_KEY = 'company_support_session_id';

    public function __construct(private readonly Session $session) {}

    public function start(Tenant $tenant, array $data): void
    {
        abort_if($this->session->has(self::SESSION_KEY), 403);

        $master = Auth::guard('web')->user();
        abort_unless($master instanceof User, 403);
        Gate::forUser($master)->authorize('support', $tenant);

        if (is_string($data['reason'] ?? null)) {
            $data['reason'] = trim($data['reason']);
        }

        $data = Validator::make($data, [
            'user_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
            'current_password' => ['required', 'string', 'max:255'],
        ])->validate();

        $this->confirmPassword($master, $data['current_password']);

        $user = $tenant->users()->where('is_active', true)->find($data['user_id']);
        if (! $user || ! $user->canAccessTenant($tenant)) {
            throw ValidationException::withMessages(['user_id' => 'Selecione um usuário ativo desta empresa.']);
        }

        if (! app(TenantTrial::class)->allowsAccess($tenant) || ! app(SubscriptionBilling::class)->allowsAccess($tenant)) {
            throw ValidationException::withMessages(['user_id' => 'O acesso da empresa está bloqueado pela assinatura ou pelo período de teste.']);
        }

        $startedAt = now()->toImmutable();
        $support = SupportSession::query()->create([
            'tenant_id' => $tenant->getKey(),
            'master_id' => $master->getKey(),
            'user_id' => $user->getKey(),
            'reason' => $data['reason'],
            'started_at' => $startedAt,
            'expires_at' => $startedAt->addMinutes(30),
        ]);

        $this->clearAuthentication();
        Auth::guard('web')->login($user);
        $this->session->put(self::SESSION_KEY, $support->getKey());
    }

    public function auditSessionId(int $tenantId, ?int $actorId): ?int
    {
        $support = request()->attributes->get(self::SESSION_KEY);

        return $support instanceof SupportSession && $support->tenant_id === $tenantId && $support->user_id === $actorId
            ? $support->id
            : null;
    }

    private function confirmPassword(User $master, #[\SensitiveParameter] string $password): void
    {
        $key = 'company-support-password:'.$master->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['current_password' => 'Aguarde um minuto antes de tentar novamente.']);
        }

        RateLimiter::hit($key, 60);

        if (! Hash::check($password, $master->getAuthPassword())) {
            throw ValidationException::withMessages(['current_password' => 'A senha informada está incorreta.']);
        }

        RateLimiter::clear($key);
    }

    public function current(): ?SupportSession
    {
        return SupportSession::query()->with(['tenant', 'master', 'user'])
            ->find($this->session->get(self::SESSION_KEY));
    }

    public function isValid(?SupportSession $support): bool
    {
        return $support !== null
            && $support->ended_at === null
            && $support->expires_at->isFuture()
            && $support->tenant !== null
            && $support->master !== null
            && $support->user?->is(Auth::guard('web')->user())
            && $support->user->canAccessTenant($support->tenant)
            && Gate::forUser($support->master)->allows('support', $support->tenant);
    }

    public function end(?SupportSession $support, bool $returnToMaster = false): void
    {
        $updated = $support === null ? 0 : SupportSession::query()->whereKey($support->getKey())
            ->whereNull('ended_at')->update(['ended_at' => now()]);

        $this->clearAuthentication();

        if ($returnToMaster && $updated === 1) {
            Auth::guard('web')->login($support->master);
        }
    }

    private function clearAuthentication(): void
    {
        Auth::guard('web')->logoutCurrentDevice();
        $this->session->invalidate();
        $this->session->regenerateToken();
    }
}
