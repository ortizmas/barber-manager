<?php

namespace App\Actions\Services;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveService
{
    public const NAME_MAX_LENGTH = 255;

    public const DESCRIPTION_MAX_LENGTH = 500;

    public const DURATION_MAX_MINUTES = 1440;

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?Service $service = null): Service
    {
        Gate::authorize($service === null ? 'create' : 'update', $service ?? Service::class);

        if (is_string($data['name'] ?? null)) {
            $data['name'] = trim($data['name']);
        }

        if (is_string($data['price'] ?? null)) {
            $data['price'] = str_replace(',', '.', trim($data['price']));
        }

        $attributes = Validator::make(['data' => $data], [
            'data.name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH, 'not_regex:/\x00/'],
            'data.description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX_LENGTH, 'not_regex:/\x00/'],
            'data.service_category_id' => [
                'bail', 'required', 'integer', 'min:1',
                Rule::exists(ServiceCategory::class, 'id')->where('tenant_id', app(TenantContext::class)->id()),
            ],
            'data.price' => ['required', 'numeric', 'regex:/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/'],
            'data.duration_minutes' => ['required', 'integer', 'between:1,'.self::DURATION_MAX_MINUTES],
            'data.is_active' => ['required', 'boolean'],
        ], [
            'not_regex' => 'O campo :attribute contém um caractere inválido.',
            'data.price.regex' => 'Informe um preço não negativo com até dez dígitos inteiros e duas casas decimais.',
            'data.service_category_id.exists' => 'Selecione uma categoria de serviço desta empresa.',
        ], [
            'data.name' => 'nome',
            'data.description' => 'descrição',
            'data.service_category_id' => 'categoria',
            'data.price' => 'preço',
            'data.duration_minutes' => 'duração',
            'data.is_active' => 'situação',
        ])->validate()['data'];

        $service ??= new Service;

        try {
            $service->fill($attributes)->saveOrFail();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'data.name' => 'Já existe um serviço com este nome nesta empresa.',
            ]);
        }

        return $service;
    }
}
