<?php

namespace App\Support;

use Illuminate\Support\Facades\Validator;

class ContactDetails
{
    public const NAME_MAX_LENGTH = 255;

    public const EMAIL_MAX_LENGTH = 255;

    public const PHONE_MAX_LENGTH = 20;

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $additionalRules
     * @param  array<string, string>  $additionalAttributes
     * @return array<string, mixed>
     */
    public static function validate(array $data, array $additionalRules = [], array $additionalAttributes = []): array
    {
        return Validator::make(['data' => $data], [
            'data.name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH, 'not_regex:/\x00/'],
            'data.email' => ['nullable', 'string', 'email', 'max:'.self::EMAIL_MAX_LENGTH],
            'data.phone' => ['nullable', 'string', 'max:'.self::PHONE_MAX_LENGTH, 'regex:/^[+0-9() .-]+$/', 'regex:/[0-9]/'],
            'data.is_active' => ['required', 'boolean'],
        ] + $additionalRules, [], [
            'data.name' => 'nome',
            'data.email' => 'e-mail',
            'data.phone' => 'telefone',
            'data.is_active' => 'situação',
        ] + $additionalAttributes)->validate()['data'];
    }
}
