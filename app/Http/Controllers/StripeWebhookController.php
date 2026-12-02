<?php

namespace App\Http\Controllers;

use App\Actions\SubscriptionCheckouts\ProcessStripeCheckoutEvent;
use App\Services\Payments\StripeWebhookSignature;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use JsonException;

class StripeWebhookController
{
    public function __invoke(Request $request, StripeWebhookSignature $signature, ProcessStripeCheckoutEvent $process): Response
    {
        $payload = $request->getContent();
        $signature->verify($payload, (string) $request->header('Stripe-Signature', ''));

        try {
            $event = json_decode($payload, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(400, 'Evento Stripe inválido.');
        }
        abort_unless(is_array($event), 400, 'Evento Stripe inválido.');

        try {
            $process->handle($event);
        } catch (ValidationException) {
            abort(422, 'Os dados da sessão não correspondem à tentativa de pagamento.');
        }

        return response()->noContent();
    }
}
