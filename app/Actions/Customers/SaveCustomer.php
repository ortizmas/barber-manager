<?php

namespace App\Actions\Customers;

use App\Models\Customer;
use App\Support\ContactDetails;
use App\Support\WhatsApp\ClickToChat;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveCustomer
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?Customer $customer = null): Customer
    {
        Gate::authorize($customer === null ? 'create' : 'update', $customer ?? Customer::class);

        $attributes = ContactDetails::validate($data, [
            'data.whatsapp_consent' => ['sometimes', 'boolean'],
        ]);

        return DB::transaction(function () use ($attributes, $customer): Customer {
            $record = $customer === null ? new Customer : Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $wasConsented = $record->whatsapp_consented_at !== null;
            $previousPhone = ClickToChat::normalizePhone($record->phone);
            $record->fill(Arr::except($attributes, ['whatsapp_consent']));
            $phone = ClickToChat::normalizePhone($record->phone);
            $consent = (bool) ($attributes['whatsapp_consent'] ?? $wasConsented);

            if ($wasConsented && $previousPhone !== $phone) {
                $consent = false;
            }

            if ($consent && $phone === null) {
                throw ValidationException::withMessages([
                    'data.phone' => 'Informe um telefone com DDD ou um número internacional com DDI e sinal de +.',
                ]);
            }

            $record->whatsapp_consented_at = $consent ? ($record->whatsapp_consented_at ?? now('UTC')) : null;
            $record->saveOrFail();

            return $customer?->refresh() ?? $record;
        });
    }
}
