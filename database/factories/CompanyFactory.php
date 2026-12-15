<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'legal_name' => $this->faker->company(),
            'display_name' => null,
            'register_entry' => 'MS Praha, C 123', 'registration_number' => '27074358',
            'vat_number' => 'CZ' . $this->faker->numerify('########'),
            'is_vat_payer' => true,
            'street' => $this->faker->streetAddress(),
            'city' => $this->faker->city(),
            'postal_code' => $this->faker->postcode(),
            'country_code' => 'CZ',
            'email' => $this->faker->companyEmail(),
            'phone' => $this->faker->phoneNumber(),
            'bank_account' => $this->faker->numerify('##########'),
            'bank_code' => '2010',
            'default_due_days' => 14,
        ];
    }
}
