<?php

namespace App\Actions\Products;

use App\Models\Product;
use App\Support\CatalogEntryDetails;
use App\Support\FinancialAmount;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveProduct
{
    public const SKU_MAX_LENGTH = 64;

    public function handle(array $data, ?Product $product = null): Product
    {
        Gate::authorize($product === null ? 'create' : 'update', $product ?? Product::class);

        if (is_string($data['sku'] ?? null)) {
            $data['sku'] = strtoupper(trim($data['sku']));
        }

        $data['price'] = FinancialAmount::normalize($data['price'] ?? null);

        $attributes = CatalogEntryDetails::validate($data, [
            'data.sku' => ['bail', 'required', 'string', 'max:'.self::SKU_MAX_LENGTH, 'regex:/\A[A-Z0-9][A-Z0-9._-]*\z/'],
            'data.price' => FinancialAmount::NON_NEGATIVE_RULES,
        ], [
            'data.sku' => 'SKU',
            'data.price' => 'preço de venda',
        ]);

        $attributes['price'] = FinancialAmount::decimal($attributes['price']);
        $product ??= new Product;

        try {
            $product->fill($attributes)->saveOrFail();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'data.sku' => 'Já existe um produto com este SKU nesta empresa.',
            ]);
        }

        return $product;
    }
}
