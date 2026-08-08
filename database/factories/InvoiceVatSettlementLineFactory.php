<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\InvoiceVatSettlementLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceVatSettlementLine>
 */
class InvoiceVatSettlementLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => CompanyFactory::new(), 'invoice_id' => InvoiceFactory::new(), 'vat_rate' => '21',
            'supply_base_amount' => '100.00', 'supply_vat_amount' => '21.00', 'supply_gross_amount' => '121.00',
            'advance_base_amount' => '0.00', 'advance_vat_amount' => '0.00', 'advance_gross_amount' => '0.00',
            'difference_base_amount' => '100.00', 'difference_vat_amount' => '21.00', 'difference_gross_amount' => '121.00',
        ];
    }
}
