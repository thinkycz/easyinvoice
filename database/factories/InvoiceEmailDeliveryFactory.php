<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InvoiceEmailStatusEnum;
use App\Models\InvoiceEmailDelivery;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<InvoiceEmailDelivery>
 */
class InvoiceEmailDeliveryFactory extends Factory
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
            'invoice_id' => InvoiceFactory::new(),
            'sent_by_user_id' => UserFactory::new(),
            'recipient' => $this->faker->safeEmail(),
            'reply_to' => $this->faker->safeEmail(),
            'subject' => $this->faker->sentence(),
            'body' => $this->faker->paragraph(),
            'status' => InvoiceEmailStatusEnum::QUEUED->value,
            'queued_at' => Carbon::now(),
            'sent_at' => null,
            'failed_at' => null,
            'transport_message_id' => null,
            'failure_summary' => null,
        ];
    }
}
