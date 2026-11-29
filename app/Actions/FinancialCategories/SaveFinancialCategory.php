<?php

namespace App\Actions\FinancialCategories;

use App\Enums\FinancialCategoryType;
use App\Models\FinancialCategory;
use App\Support\CatalogEntryDetails;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveFinancialCategory
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?FinancialCategory $category = null): FinancialCategory
    {
        Gate::authorize($category === null ? 'create' : 'update', $category ?? FinancialCategory::class);

        $attributes = CatalogEntryDetails::validate($data, [
            'data.type' => ['required', Rule::enum(FinancialCategoryType::class)],
        ], [
            'data.type' => 'tipo',
        ]);

        $category ??= new FinancialCategory;

        try {
            $category->fill($attributes)->saveOrFail();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'data.name' => 'Já existe uma categoria financeira com este nome e tipo nesta empresa.',
            ]);
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23503' || ! preg_match('/financial_(entries|obligations)_category_foreign/', $exception->getMessage())) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'data.type' => 'O tipo de uma categoria usada em lançamentos não pode ser alterado.',
            ]);
        }

        return $category;
    }
}
