<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Thinkycz\LaravelCore\Models\BaseModel;

class InvoiceAdvanceTaxDocument extends BaseModel
{
    /**
     * @param Builder<static> $builder
     */
    public static function querySelect(Builder $builder): void { $builder->getQuery()->select($builder->qualifyColumn('*')); }

    /**
     * @param Builder<static> $builder
     */
    public static function scopeSearch(Builder $builder, string $search): void
    {
        $builder->getQuery()->where($builder->qualifyColumn('invoice_payment_id'), $search);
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
     * Payment id getter.
     */
    public function getInvoicePaymentId(): int { return $this->assertInt('invoice_payment_id'); }

    /**
     * Tax-document id getter.
     */
    public function getTaxDocumentId(): int { return $this->assertInt('tax_document_id'); }

    /**
     * Correction-document id getter.
     */
    public function getCorrectionDocumentId(): int|null { return $this->assertNullableInt('correction_document_id'); }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function proforma(): BelongsTo { return $this->belongsTo(Invoice::class, 'proforma_id'); }

    /**
     * @return BelongsTo<InvoicePayment, $this>
     */
    public function invoicePayment(): BelongsTo { return $this->belongsTo(InvoicePayment::class); }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function taxDocument(): BelongsTo { return $this->belongsTo(Invoice::class, 'tax_document_id'); }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function correctionDocument(): BelongsTo { return $this->belongsTo(Invoice::class, 'correction_document_id'); }

    /**
     * @return HasMany<InvoiceAdvanceTaxCorrection, $this>
     */
    public function corrections(): HasMany { return $this->hasMany(InvoiceAdvanceTaxCorrection::class); }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'company_id' => 'integer', 'proforma_id' => 'integer', 'invoice_payment_id' => 'integer',
            'tax_document_id' => 'integer', 'correction_document_id' => 'integer',
        ];
    }
}
