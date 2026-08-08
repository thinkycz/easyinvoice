<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InvoiceAdvanceTaxCorrectionCauseEnum;
use App\Models\InvoiceAdvanceTaxCorrection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceAdvanceTaxCorrection>
 */
class InvoiceAdvanceTaxCorrectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => CompanyFactory::new(), 'invoice_advance_tax_document_id' => InvoiceAdvanceTaxDocumentFactory::new(),
            'invoice_payment_refund_id' => null, 'corrects_document_id' => InvoiceFactory::new(),
            'correction_document_id' => InvoiceFactory::new(), 'cause' => InvoiceAdvanceTaxCorrectionCauseEnum::PAYMENT_REVERSAL->value,
            'event_key' => \fake()->unique()->uuid(),
        ];
    }
}
