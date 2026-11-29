<?php

namespace App\Actions\PaymentMethods;

use App\Enums\PaymentMethodType;
use App\Models\PaymentMethod;
use App\Support\CatalogEntryDetails;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SavePaymentMethod
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?PaymentMethod $method = null): PaymentMethod
    {
        Gate::authorize($method === null ? 'create' : 'update', $method ?? PaymentMethod::class);

        $attributes = CatalogEntryDetails::validate($data, [
            'data.type' => ['required', Rule::enum(PaymentMethodType::class)],
        ], [
            'data.type' => 'tipo',
        ]);

        $method ??= new PaymentMethod;

        try {
            $method->fill($attributes)->saveOrFail();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'data.name' => 'Já existe um método de pagamento com este nome nesta empresa.',
            ]);
        }

        return $method;
    }
}
