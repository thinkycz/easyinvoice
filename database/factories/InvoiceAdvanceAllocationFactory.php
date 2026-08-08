<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\InvoiceAdvanceAllocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceAdvanceAllocation>
 */
class InvoiceAdvanceAllocationFactory extends Factory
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
            'proforma_id' => InvoiceFactory::new(),
            'final_invoice_id' => InvoiceFactory::new(),
            'invoice_payment_id' => InvoicePaymentFactory::new(),
            'amount' => '100.00',
        ];
    }
}
