<?php

namespace App\Actions\Customers;

use App\Models\Customer;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class SaveCustomer
{
    public const NAME_MAX_LENGTH = 255;

    public const EMAIL_MAX_LENGTH = 255;

    public const PHONE_MAX_LENGTH = 20;

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?Customer $customer = null): Customer
    {
        Gate::authorize($customer === null ? 'create' : 'update', $customer ?? Customer::class);

        $attributes = Validator::make(['data' => $data], [
            'data.name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'data.email' => ['nullable', 'string', 'email', 'max:'.self::EMAIL_MAX_LENGTH],
            'data.phone' => ['nullable', 'string', 'max:'.self::PHONE_MAX_LENGTH, 'regex:/^[+0-9() .-]+$/', 'regex:/[0-9]/'],
            'data.is_active' => ['required', 'boolean'],
        ], [], [
            'data.name' => 'nome',
            'data.email' => 'e-mail',
            'data.phone' => 'telefone',
            'data.is_active' => 'situação',
        ])->validate()['data'];

        $customer ??= new Customer;
        $customer->fill($attributes)->save();

        return $customer;
    }
}
