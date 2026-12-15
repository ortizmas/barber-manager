<?php

namespace App\Actions\Tenants;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Documents\Cnpj;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Self-service signup: a barbershop registers its own company from the public
 * page and starts on the configured trial.
 *
 * Reuses `OnboardTenant`, so the company gets its main branch and the owner
 * receives the invitation e-mail. The owner only gets a password through that
 * e-mail, which verifies the address before the first access.
 *
 * When the CNPJ or the e-mail is already registered nothing is created and
 * `null` is returned. The caller must answer both outcomes the same way, so
 * the public page never reveals which companies or e-mails exist.
 */
class RegisterTenant
{
    public function __construct(private readonly OnboardTenant $onboardTenant) {}

    public static function isAvailable(): bool
    {
        return (bool) config('tenant.self_signup.enabled') && (int) config('tenant.trial_days') > 0;
    }

    /**
     * @param  array{name: string, document: string, phone?: string|null}  $company
     * @param  array{name: string, email: string}  $owner
     */
    public function handle(array $company, array $owner): ?Tenant
    {
        if (! self::isAvailable()) {
            throw new RuntimeException('O cadastro público de empresas está desativado.');
        }

        $document = Cnpj::normalize($company['document']);
        $email = Str::lower(trim($owner['email']));

        if ($this->alreadyRegistered($document, $email)) {
            Log::info('Cadastro público ignorado: CNPJ ou e-mail já cadastrado.');

            return null;
        }

        try {
            return $this->onboardTenant->handle(
                [
                    'name' => $company['name'],
                    'document' => $company['document'],
                    'email' => $email,
                    'phone' => $company['phone'] ?? null,
                ],
                ['name' => $owner['name'], 'email' => $email],
            );
        } catch (UniqueConstraintViolationException) {
            // A concurrent signup took the same CNPJ or e-mail.
            Log::info('Cadastro público ignorado: CNPJ ou e-mail já cadastrado.');

            return null;
        }
    }

    private function alreadyRegistered(?string $document, string $email): bool
    {
        return ($document !== null && Tenant::withTrashed()->where('document', $document)->exists())
            || User::query()->whereRaw('lower(email) = ?', [$email])->exists();
    }
}
