<?php

namespace App\Http\Requests;

use App\Rules\Cnpj;
use App\Support\ContactDetails;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the public signup form. Only format rules live here: whether the
 * CNPJ or the e-mail is already registered is never reported back, to avoid
 * enumeration (see `RegisterTenant`).
 */
class TenantSignupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'min:2', 'max:255', 'not_regex:/\x00/'],
            'document' => ['required', 'string', 'max:20', new Cnpj],
            'phone' => ['nullable', 'string', 'max:'.ContactDetails::PHONE_MAX_LENGTH, 'regex:/\A\+?(?:[(). -]*[0-9]){10,15}[(). -]*\z/'],
            'owner_name' => ['required', 'string', 'min:2', 'max:'.ContactDetails::NAME_MAX_LENGTH, 'not_regex:/\x00/'],
            'email' => ['required', 'string', 'max:255', 'email:rfc'],
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Informe um telefone válido com DDD.'];
    }

    public function attributes(): array
    {
        return [
            'company_name' => 'nome da barbearia',
            'document' => 'CNPJ',
            'phone' => 'telefone',
            'owner_name' => 'seu nome',
            'email' => 'e-mail',
        ];
    }
}
