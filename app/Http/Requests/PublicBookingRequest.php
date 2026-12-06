<?php

namespace App\Http\Requests;

use App\Support\ContactDetails;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Gate;

class PublicBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('bookPublicly', $this->route('tenant'));
    }

    public function rules(): array
    {
        $isBooking = $this->isMethod('POST');
        $rules = [
            'branch_id' => [$isBooking ? 'required' : 'required_with:service_id,professional_id,date', 'integer', 'min:1'],
            'service_id' => [$isBooking ? 'required' : 'required_with:branch_id,professional_id,date', 'integer', 'min:1'],
            'professional_id' => [$isBooking ? 'required' : 'required_with:branch_id,service_id,date', 'integer', 'min:1'],
        ];

        if (! $isBooking) {
            return $rules + ['date' => ['required_with:branch_id,service_id,professional_id', 'date_format:Y-m-d', 'not_regex:/^0000-/']];
        }

        return $rules + [
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i:sP', 'not_regex:/^0000-/'],
            'whatsapp_consent' => ['sometimes', 'boolean'],
            'customer_name' => ['required', 'string', 'max:'.ContactDetails::NAME_MAX_LENGTH, 'not_regex:/\x00/'],
            'phone' => ['required', 'string', 'max:'.ContactDetails::PHONE_MAX_LENGTH, 'regex:/\A\+?(?:[(). -]*[0-9]){10,15}[(). -]*\z/'],
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Informe um telefone válido com DDD.'];
    }

    public function attributes(): array
    {
        return [
            'branch_id' => 'unidade',
            'service_id' => 'serviço',
            'professional_id' => 'profissional',
            'date' => 'data',
            'starts_at' => 'horário',
            'customer_name' => 'nome',
            'phone' => 'telefone',
            'whatsapp_consent' => 'autorização para contato pelo WhatsApp',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        if (! $this->isMethod('POST') || $this->expectsJson()) {
            parent::failedValidation($validator);
        }

        throw new HttpResponseException(redirect($this->getRedirectUrl())
            ->withErrors($validator, $this->errorBag));
    }

    protected function getRedirectUrl(): string
    {
        return $this->isMethod('GET')
            ? route('public-booking.show', ['tenant' => $this->route('tenant')])
            : parent::getRedirectUrl();
    }
}
