<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\InvoiceAdvanceTaxDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceAdvanceTaxDocument>
 */
class InvoiceAdvanceTaxDocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => CompanyFactory::new(), 'proforma_id' => InvoiceFactory::new(),
            'invoice_payment_id' => InvoicePaymentFactory::new(), 'tax_document_id' => InvoiceFactory::new(),
            'correction_document_id' => null,
        ];
    }
}
