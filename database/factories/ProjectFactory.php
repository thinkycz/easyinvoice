<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ProjectStatusEnum;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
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
            'client_id' => ClientFactory::new(),
            'name' => $this->faker->words(3, true),
            'project_number' => $this->faker->optional()->bothify('PRJ-####'),
            'contract_number' => null,
            'hourly_rate' => '1500.00',
            'payment_due_days' => null,
            'status' => ProjectStatusEnum::ACTIVE->value,
            'notes' => null,
        ];
    }
}
