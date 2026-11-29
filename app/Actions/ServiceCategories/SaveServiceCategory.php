<?php

namespace App\Actions\ServiceCategories;

use App\Models\ServiceCategory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveServiceCategory
{
    public const NAME_MAX_LENGTH = 255;

    public const DESCRIPTION_MAX_LENGTH = 500;

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?ServiceCategory $category = null): ServiceCategory
    {
        Gate::authorize($category === null ? 'create' : 'update', $category ?? ServiceCategory::class);

        if (is_string($data['name'] ?? null)) {
            $data['name'] = trim($data['name']);
        }

        $attributes = Validator::make(['data' => $data], [
            'data.name' => ['bail', 'required', 'string', 'max:'.self::NAME_MAX_LENGTH, 'not_regex:/\x00/'],
            'data.description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX_LENGTH, 'not_regex:/\x00/'],
            'data.is_active' => ['required', 'boolean'],
        ], [
            'not_regex' => 'O campo :attribute contém um caractere inválido.',
        ], [
            'data.name' => 'nome',
            'data.description' => 'descrição',
            'data.is_active' => 'situação',
        ])->validate()['data'];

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
