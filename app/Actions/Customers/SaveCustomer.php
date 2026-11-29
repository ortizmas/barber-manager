<?php

namespace App\Actions\Customers;

use App\Models\Customer;
use App\Support\ContactDetails;
use Illuminate\Support\Facades\Gate;

class SaveCustomer
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?Customer $customer = null): Customer
    {
        Gate::authorize($customer === null ? 'create' : 'update', $customer ?? Customer::class);

        $attributes = ContactDetails::validate($data);

        $customer ??= new Customer;
        $customer->fill($attributes)->save();

        return $customer;
    }
}
