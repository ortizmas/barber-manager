<?php

namespace App\Actions\ServiceCategories;

use App\Models\ServiceCategory;
use App\Support\CatalogEntryDetails;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveServiceCategory
{
    public const NAME_MAX_LENGTH = CatalogEntryDetails::NAME_MAX_LENGTH;

    public const DESCRIPTION_MAX_LENGTH = CatalogEntryDetails::DESCRIPTION_MAX_LENGTH;

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?ServiceCategory $category = null): ServiceCategory
    {
        Gate::authorize($category === null ? 'create' : 'update', $category ?? ServiceCategory::class);

        $attributes = CatalogEntryDetails::validate($data);

        $category ??= new ServiceCategory;

        try {
            $category->fill($attributes)->saveOrFail();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'data.name' => 'Já existe uma categoria de serviço com este nome nesta empresa.',
            ]);
        }

        return $category;
    }
}
