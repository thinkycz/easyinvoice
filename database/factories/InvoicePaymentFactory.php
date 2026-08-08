<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InvoicePaymentSourceEnum;
use App\Models\InvoicePayment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<InvoicePayment>
 */
class InvoicePaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => CompanyFactory::new(), 'invoice_id' => InvoiceFactory::new(),
            'recorded_by_user_id' => UserFactory::new(), 'amount' => '100.00', 'paid_on' => Carbon::today(),
            'source' => InvoicePaymentSourceEnum::MANUAL->value, 'variable_symbol' => null,
            'reference' => null, 'note' => null, 'reversed_at' => null,
            'reversed_by_user_id' => null, 'reversal_reason' => null,
        ];
    }
}
