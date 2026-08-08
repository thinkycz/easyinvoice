<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Thinkycz\LaravelCore\Models\BaseModel;

class InvoiceAdvanceAllocation extends BaseModel
{
    /**
     * Base select query.
     *
     * @param Builder<static> $builder
     */
    public static function querySelect(Builder $builder): void
    {
        $builder->getQuery()->select($builder->qualifyColumn('*'));
    }

    /**
     * Search scope.
     *
     * @param Builder<static> $builder
     */
    public static function scopeSearch(Builder $builder, string $search): void
    {
        $builder->getQuery()->where($builder->qualifyColumn('amount'), $search);
    }

    /**
     * Company id getter.
     */
    public function getCompanyId(): int { return $this->assertInt('company_id'); }

    /**
     * Proforma id getter.
     */
    public function getProformaId(): int { return $this->assertInt('proforma_id'); }

    /**
     * Final invoice id getter.
     */
    public function getFinalInvoiceId(): int { return $this->assertInt('final_invoice_id'); }

    /**
     * Payment id getter.
     */
    public function getInvoicePaymentId(): int { return $this->assertInt('invoice_payment_id'); }

    /**
     * Allocated amount getter.
     */
    public function getAmount(): string { return $this->assertString('amount'); }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function proforma(): BelongsTo { return $this->belongsTo(Invoice::class, 'proforma_id'); }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function finalInvoice(): BelongsTo { return $this->belongsTo(Invoice::class, 'final_invoice_id'); }

    /**
     * @return BelongsTo<InvoicePayment, $this>
     */
    public function invoicePayment(): BelongsTo { return $this->belongsTo(InvoicePayment::class); }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'company_id' => 'integer', 'proforma_id' => 'integer', 'final_invoice_id' => 'integer',
            'invoice_payment_id' => 'integer', 'amount' => 'decimal:2',
        ];
    }
}
