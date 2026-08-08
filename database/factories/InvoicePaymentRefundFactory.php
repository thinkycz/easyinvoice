<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\InvoicePaymentRefund;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<InvoicePaymentRefund>
 */
class InvoicePaymentRefundFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => CompanyFactory::new(), 'invoice_id' => InvoiceFactory::new(),
            'invoice_payment_id' => InvoicePaymentFactory::new(), 'recorded_by_user_id' => UserFactory::new(),
            'amount' => '10.00', 'refunded_on' => Carbon::today(), 'reason' => 'Advance returned',
            'reference' => null, 'note' => null, 'reversed_at' => null,
            'reversed_by_user_id' => null, 'reversal_reason' => null,
        ];
    }
}
