<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InvoiceAdvanceTaxCorrectionCauseEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Thinkycz\LaravelCore\Models\BaseModel;

class InvoiceAdvanceTaxCorrection extends BaseModel
{
    /**
     * @param Builder<static> $builder
     */
    public static function querySelect(Builder $builder): void { $builder->getQuery()->select($builder->qualifyColumn('*')); }

    /**
     * @param Builder<static> $builder
     */
    public static function scopeSearch(Builder $builder, string $search): void { $builder->getQuery()->where($builder->qualifyColumn('event_key'), 'like', '%' . $search . '%'); }

    /**
     * Company id getter.
     */
    public function getCompanyId(): int { return $this->assertInt('company_id'); }

    /**
     * Root lineage id getter.
     */
    public function getInvoiceAdvanceTaxDocumentId(): int { return $this->assertInt('invoice_advance_tax_document_id'); }

    /**
     * Refund id getter.
     */
    public function getInvoicePaymentRefundId(): int|null { return $this->assertNullableInt('invoice_payment_refund_id'); }

    /**
     * Corrected document id getter.
     */
    public function getCorrectsDocumentId(): int { return $this->assertInt('corrects_document_id'); }

    /**
     * Correction document id getter.
     */
    public function getCorrectionDocumentId(): int { return $this->assertInt('correction_document_id'); }

    /**
     * Cause getter.
     */
    public function getCause(): InvoiceAdvanceTaxCorrectionCauseEnum { return InvoiceAdvanceTaxCorrectionCauseEnum::from($this->assertString('cause')); }

    /**
     * Idempotency key getter.
     */
    public function getEventKey(): string { return $this->assertString('event_key'); }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }

    /**
     * @return BelongsTo<InvoiceAdvanceTaxDocument, $this>
     */
    public function advanceTaxDocument(): BelongsTo { return $this->belongsTo(InvoiceAdvanceTaxDocument::class, 'invoice_advance_tax_document_id'); }

    /**
     * @return BelongsTo<InvoicePaymentRefund, $this>
     */
    public function invoicePaymentRefund(): BelongsTo { return $this->belongsTo(InvoicePaymentRefund::class); }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function correctsDocument(): BelongsTo { return $this->belongsTo(Invoice::class, 'corrects_document_id'); }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function correctionDocument(): BelongsTo { return $this->belongsTo(Invoice::class, 'correction_document_id'); }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'company_id' => 'integer', 'invoice_advance_tax_document_id' => 'integer',
            'invoice_payment_refund_id' => 'integer', 'corrects_document_id' => 'integer',
            'correction_document_id' => 'integer',
        ];
    }
}
