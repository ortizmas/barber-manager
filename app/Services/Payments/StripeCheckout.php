<?php

namespace App\Services\Payments;

use App\Enums\SubscriptionCheckoutStatus;
use App\Models\Subscription;
use App\Models\SubscriptionCheckout;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class StripeCheckout
{
    private const UNAVAILABLE = 'Não foi possível confirmar a operação com o gateway. Confira as configurações ou tente novamente.';

    public function isEnabled(): bool
    {
        $mode = config('stripe.live_mode') ? 'live' : 'test';
        $secret = config('stripe.secret');

        return (bool) config('stripe.checkout_enabled') && is_string($secret)
            && preg_match('/\A(?:sk|rk)_'.$mode.'_[a-zA-Z0-9_]+\z/', $secret) === 1;
    }

    public function create(Subscription $subscription, SubscriptionCheckout $checkout): array
    {
        $this->authorizeMode($checkout);

        $returnUrl = rtrim(config('app.url'), '/').route('saas.checkout.return', absolute: false);

        return $this->send($checkout, 'POST', 'checkout/sessions', [
            'mode' => 'payment',
            'allowed_payment_method_types' => ['card'],
            'adaptive_pricing' => ['enabled' => 'false'],
            'success_url' => $returnUrl,
            'cancel_url' => $returnUrl,
            'client_reference_id' => $checkout->reference,
            'line_items' => [[
                'price_data' => [
                    'currency' => strtolower($checkout->currency),
                    'unit_amount' => $checkout->amount_minor,
                    'product_data' => ['name' => 'Assinatura SaaS — '.$subscription->plan_name],
                ],
                'quantity' => 1,
            ]],
        ], $checkout->reference);
    }

    public function retrieve(SubscriptionCheckout $checkout, ?string $sessionId = null): array
    {
        $this->authorizeMode($checkout);

        $sessionId ??= $checkout->gateway_session_id;
        if ($sessionId === null || ! $this->validSessionId($sessionId, $checkout->live_mode)) {
            throw ValidationException::withMessages(['checkout' => 'Informe o identificador da sessão Stripe do mesmo ambiente.']);
        }

        $attributes = $this->send($checkout, 'GET', 'checkout/sessions/'.rawurlencode($sessionId));
        if ($attributes['gateway_session_id'] !== $sessionId) {
            throw $this->unavailable();
        }

        return $attributes;
    }

    public function expire(SubscriptionCheckout $checkout): array
    {
        $this->authorizeMode($checkout);

        return $this->send($checkout, 'POST', 'checkout/sessions/'.rawurlencode($checkout->gateway_session_id).'/expire',
            idempotencyKey: 'expire-'.$checkout->reference);
    }

    private function authorizeMode(SubscriptionCheckout $checkout): void
    {
        if (! $this->isEnabled() || $checkout->live_mode !== (bool) config('stripe.live_mode')) {
            throw $this->unavailable();
        }
    }

    private function send(SubscriptionCheckout $checkout, string $method, string $path, array $data = [], ?string $idempotencyKey = null): array
    {
        $http = Http::baseUrl('https://api.stripe.com/v1/')->asForm()->acceptJson()
            ->withToken(config('stripe.secret'))
            ->withHeaders(['Stripe-Version' => '2026-11-18.endive'])
            ->withoutRedirecting()->connectTimeout(4)->timeout(10)
            ->when($idempotencyKey !== null, fn (PendingRequest $http) => $http->withHeader('Idempotency-Key', $idempotencyKey));

        try {
            $response = $method === 'GET' ? $http->get($path) : $http->post($path, $data);
        } catch (ConnectionException) {
            throw $this->unavailable();
        }

        $body = $response->json();
        if (! $response->successful()) {
            $this->rejected($response->status(), is_array($body) ? $body : [], $response->header('Request-Id'));
        }
        if (! is_array($body)) {
            throw $this->unavailable();
        }

        return $this->sessionAttributes($checkout, $body);
    }

    public function sessionAttributes(SubscriptionCheckout $checkout, array $body): array
    {
        $id = $body['id'] ?? null;
        $expiresAt = $body['expires_at'] ?? null;
        if (! is_string($id) || ! $this->validSessionId($id, $checkout->live_mode)
            || ($checkout->gateway_session_id !== null && $checkout->gateway_session_id !== $id)
            || ($body['object'] ?? null) !== 'checkout.session' || ($body['mode'] ?? null) !== 'payment'
            || ($body['livemode'] ?? null) !== $checkout->live_mode
            || ($body['client_reference_id'] ?? null) !== $checkout->reference
            || ($body['amount_total'] ?? null) !== $checkout->amount_minor
            || ($body['currency'] ?? null) !== strtolower($checkout->currency)
            || ! is_int($expiresAt) || $expiresAt <= 0) {
            throw $this->unavailable();
        }

        $status = match ([$body['status'] ?? null, $body['payment_status'] ?? null]) {
            ['open', 'unpaid'] => SubscriptionCheckoutStatus::Open,
            ['complete', 'unpaid'] => SubscriptionCheckoutStatus::Processing,
            ['complete', 'paid'] => SubscriptionCheckoutStatus::Paid,
            ['expired', 'unpaid'] => SubscriptionCheckoutStatus::Expired,
            default => throw $this->unavailable(),
        };

        $url = null;
        if ($status === SubscriptionCheckoutStatus::Open) {
            $url = $body['url'] ?? null;
            if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
                || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_HOST) !== 'checkout.stripe.com'
                || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PORT) !== null) {
                throw $this->unavailable();
            }
        }

        return [
            'gateway_session_id' => $id,
            'status' => $status,
            'checkout_url' => $url,
            'expires_at' => CarbonImmutable::createFromTimestampUTC($expiresAt),
        ];
    }

    private function validSessionId(string $id, bool $liveMode): bool
    {
        return strlen($id) <= 255 && preg_match('/\Acs_'.($liveMode ? 'live' : 'test').'_[a-zA-Z0-9]+\z/', $id) === 1;
    }

    /**
     * Logs the gateway error (Stripe masks keys in its messages) and tells apart the
     * answers that guarantee no session exists, so the caller can discard the attempt.
     */
    private function rejected(int $status, array $body, string $requestId): never
    {
        $type = data_get($body, 'error.type');
        Log::warning('Stripe recusou a requisição.', [
            'status' => $status,
            'request_id' => $requestId,
            'type' => $type,
            'code' => data_get($body, 'error.code'),
            'param' => data_get($body, 'error.param'),
            'message' => data_get($body, 'error.message'),
        ]);

        if (in_array($status, [400, 401, 403], true) && $type !== 'idempotency_error') {
            throw StripeRequestRejected::withMessages(['checkout' => self::UNAVAILABLE]);
        }

        throw $this->unavailable();
    }

    private function unavailable(): ValidationException
    {
        return ValidationException::withMessages(['checkout' => self::UNAVAILABLE]);
    }
}
