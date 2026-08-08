<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InvoiceSequenceTypeEnum;
use App\Models\InvoiceSequence;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceSequence>
 */
class InvoiceSequenceFactory extends Factory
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
            'sequence_type' => InvoiceSequenceTypeEnum::OFFICIAL->value,
            'period' => '202608',
            'last_number' => 1,
        ];
    }
}
