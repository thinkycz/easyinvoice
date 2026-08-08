<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => CompanyFactory::new(),
            'name' => $this->faker->company(),
            'registration_number' => $this->faker->numerify('########'),
            'vat_number' => 'CZ' . $this->faker->numerify('########'),
            'street' => $this->faker->streetAddress(),
            'city' => $this->faker->city(),
            'postal_code' => $this->faker->postcode(),
            'country_code' => 'CZ',
            'email' => $this->faker->companyEmail(),
            'phone' => $this->faker->phoneNumber(),
            'payment_due_days' => null,
            'notes' => null,
            'archived_at' => null,
        ];
    }
}
