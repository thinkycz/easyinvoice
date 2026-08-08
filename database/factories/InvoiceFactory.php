<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InvoiceStatusEnum;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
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
            'project_id' => null,
            'created_by' => UserFactory::new(),
            'number' => null,
            'variable_symbol' => null,
            'issue_date' => Carbon::today(),
            'tax_date' => Carbon::today(),
            'due_date' => Carbon::today()->addDays(14),
            'currency' => 'CZK',
            'notes' => null,
            'total_without_vat' => '0.00',
            'total_vat' => '0.00',
            'total_with_vat' => '0.00',
            'status' => InvoiceStatusEnum::DRAFT->value,
            'company_snapshot' => null,
            'client_snapshot' => null,
            'bank_snapshot' => null,
            'issued_at' => null,
            'paid_at' => null,
            'pdf_path' => null,
            'pdf_generated_at' => null,
        ];
    }
}
