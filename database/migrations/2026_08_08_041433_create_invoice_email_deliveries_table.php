<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Thinkycz\LaravelCore\Support\Resolver;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Resolver::resolveSchemaBuilder()->create('invoice_email_deliveries', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('sent_by_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('recipient', 190);
            $table->string('reply_to', 190);
            $table->string('subject');
            $table->text('body');
            $table->string('status', 20);
            $table->timestamp('queued_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('transport_message_id')->nullable();
            $table->string('failure_summary', 500)->nullable();
            $table->timestamps();
            $table->index(['company_id', 'invoice_id', 'created_at']);
            $table->index(['company_id', 'status']);
        });
    }
};
