<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\InvoiceAdvanceTaxLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceAdvanceTaxLine>
 */
class InvoiceAdvanceTaxLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => CompanyFactory::new(), 'invoice_id' => InvoiceFactory::new(), 'vat_rate' => '21',
            'base_amount' => '100.00', 'vat_amount' => '21.00', 'gross_amount' => '121.00',
        ];
    }
}
