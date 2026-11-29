<?php

namespace App\Support;

use Illuminate\Support\Facades\Validator;

class CatalogEntryDetails
{
    public const NAME_MAX_LENGTH = 255;

    public const DESCRIPTION_MAX_LENGTH = 500;

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $additionalRules
     * @param  array<string, string>  $additionalAttributes
     * @return array<string, mixed>
     */
    public static function validate(array $data, array $additionalRules = [], array $additionalAttributes = []): array
    {
        if (is_string($data['name'] ?? null)) {
            $data['name'] = trim($data['name']);
        }

        return Validator::make(['data' => $data], [
            'data.name' => ['bail', 'required', 'string', 'max:'.self::NAME_MAX_LENGTH, 'not_regex:/\x00/'],
            'data.description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX_LENGTH, 'not_regex:/\x00/'],
            'data.is_active' => ['required', 'boolean'],
        ] + $additionalRules, [
            'not_regex' => 'O campo :attribute contém um caractere inválido.',
        ], [
            'data.name' => 'nome',
            'data.description' => 'descrição',
            'data.is_active' => 'situação',
        ] + $additionalAttributes)->validate()['data'];
    }
}
