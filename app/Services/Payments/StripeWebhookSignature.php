<?php

namespace App\Services\Payments;

class StripeWebhookSignature
{
    public function verify(string $payload, string $header): void
    {
        $secret = config('stripe.webhook_secret');
        abort_unless(is_string($secret) && preg_match('/\Awhsec_[a-zA-Z0-9_]+\z/', $secret), 503, 'Webhook indisponível.');
        abort_if(strlen($payload) > 262144 || strlen($header) > 4096, 413, 'Requisição acima do limite.');

        $timestamps = $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't') {
                $timestamps[] = $value;
            }
            if ($key === 'v1' && preg_match('/\A[a-f0-9]{64}\z/', $value)) {
                $signatures[] = $value;
            }
        }

        $timestamp = $timestamps[0] ?? '';
        abort_unless(count($timestamps) === 1 && preg_match('/\A[0-9]{1,10}\z/', $timestamp)
            && abs(now('UTC')->timestamp - (int) $timestamp) <= 300, 400, 'Assinatura Stripe inválida.');

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return;
            }
        }

        abort(400, 'Assinatura Stripe inválida.');
    }
}
