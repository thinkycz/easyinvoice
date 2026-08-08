<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\InvoiceItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceItem>
 */
class InvoiceItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => InvoiceFactory::new(),
            'corrected_invoice_item_id' => null,
            'description' => $this->faker->sentence(),
            'quantity' => '1.000',
            'unit' => 'ks',
            'unit_price_without_vat' => '1000.00',
            'vat_rate_snapshot' => '21.00',
            'total_without_vat' => '1000.00',
            'total_vat' => '210.00',
            'total_with_vat' => '1210.00',
            'order_index' => 0,
        ];
    }
}
