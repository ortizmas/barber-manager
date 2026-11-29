<?php

namespace App\Actions\Suppliers;

use App\Models\Supplier;
use App\Rules\Cnpj;
use App\Support\ContactDetails;
use App\Support\Documents\Cnpj as CnpjDocument;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveSupplier
{
    public const CNPJ_MAX_LENGTH = 18;

    public function handle(array $data, ?Supplier $supplier = null): Supplier
    {
        Gate::authorize($supplier === null ? 'create' : 'update', $supplier ?? Supplier::class);

        if (is_string($data['name'] ?? null)) {
            $data['name'] = trim($data['name']);
        }

        if (is_string($data['cnpj'] ?? null)) {
            $data['cnpj'] = trim($data['cnpj']);
        }

        $attributes = ContactDetails::validate($data, [
            'data.cnpj' => ['bail', 'nullable', 'string', 'max:'.self::CNPJ_MAX_LENGTH, new Cnpj(allowAlphanumeric: true)],
        ], ['data.cnpj' => 'CNPJ']);

        if (array_key_exists('cnpj', $attributes)) {
            $attributes['cnpj'] = CnpjDocument::normalizeRegistration($attributes['cnpj']);
        }

        $supplier ??= new Supplier;

        try {
            $supplier->fill($attributes)->saveOrFail();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'data.cnpj' => 'Já existe um fornecedor com este CNPJ nesta empresa.',
            ]);
        }

        return $supplier;
    }
}
