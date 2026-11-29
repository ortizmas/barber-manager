<?php

namespace Database\Factories;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(5)),
            'document' => null,
            'email' => fake()->unique()->companyEmail(),
            'phone' => fake()->numerify('(##) #####-####'),
            'status' => TenantStatus::Active,
            'timezone' => 'America/Sao_Paulo',
            'currency' => 'BRL',
            'primary_color' => null,
            'secondary_color' => null,
            'trial_ends_at' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['status' => TenantStatus::Inactive]);
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => ['status' => TenantStatus::Suspended]);
    }

    public function onTrial(): static
    {
        return $this->state(fn (): array => ['trial_ends_at' => now()->addDays(14)]);
    }
}
