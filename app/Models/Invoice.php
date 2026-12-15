<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Thinkycz\LaravelCore\Models\BaseModel;

class Invoice extends BaseModel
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
        $builder->where(static function (Builder $query) use ($builder, $search): void {
            $query->getQuery()->where($builder->qualifyColumn('number'), 'like', '%' . $search . '%')
                ->orWhere($builder->qualifyColumn('notes'), 'like', '%' . $search . '%');
        });
    }

    /**
     * @param Builder<static> $builder
     */
    public static function scopeCompanyId(Builder $builder, int $companyId): void { $builder->getQuery()->where($builder->qualifyColumn('company_id'), $companyId); }

    /**
     * Company id getter.
     */
    public function getCompanyId(): int { return $this->assertInt('company_id'); }

    /**
     * Client id getter.
     */
    public function getClientId(): int { return $this->assertInt('client_id'); }

    /**
     * Project id getter.
     */
    public function getProjectId(): int|null { return $this->assertNullableInt('project_id'); }

    /**
     * Creator id getter.
     */
    public function getCreatedBy(): int { return $this->assertInt('created_by'); }

    /**
     * Number getter.
     */
    public function getNumber(): string|null { return $this->assertNullableString('number'); }

    /**
     * Variable-symbol getter.
     */
    public function getVariableSymbol(): string|null { return $this->assertNullableString('variable_symbol'); }

    /**
     * Issue date getter.
     */
    public function getIssueDate(): Carbon { return $this->assertCarbon('issue_date'); }

    /**
     * Tax date getter.
     */
    public function getTaxDate(): Carbon|null { return $this->assertNullableCarbon('tax_date'); }

    /**
     * Due date getter.
     */
    public function getDueDate(): Carbon|null { return $this->assertNullableCarbon('due_date'); }

    /**
     * Decimal CZK per foreign unit.
     */
    public function getExchangeRate(): string|null { return $this->assertNullableString('exchange_rate'); }

    /**
     * Effective date for the quoted rate.
     */
    public function getRateDate(): string|null { return $this->assertNullableString('rate_date'); }

    /**
     * Rate provenance.
     */
    public function getRateSource(): string|null { return $this->assertNullableString('rate_source'); }

    /**
     * Currency getter.
     */
    public function getCurrency(): string { return $this->assertString('currency'); }

    /**
     * Notes getter.
     */
    public function getNotes(): string|null { return $this->assertNullableString('notes'); }

    /**
     * Total excluding VAT getter.
     */
    public function getTotalWithoutVat(): string { return $this->assertString('total_without_vat'); }

    /**
     * VAT total getter.
     */
    public function getTotalVat(): string { return $this->assertString('total_vat'); }

    /**
     * Total including VAT getter.
     */
    public function getTotalWithVat(): string { return $this->assertString('total_with_vat'); }

    /**
     * Status getter.
     */
    public function getStatus(): InvoiceStatusEnum { return InvoiceStatusEnum::from($this->assertString('status')); }

    /**
     * Document-type getter.
     */
    public function getDocumentType(): InvoiceDocumentTypeEnum { return InvoiceDocumentTypeEnum::from($this->assertString('document_type')); }

    /**
     * Corrected invoice id getter.
     */
    public function getCorrectedInvoiceId(): int|null { return $this->assertNullableInt('corrected_invoice_id'); }

    /**
     * Source proforma id getter.
     */
    public function getSourceProformaId(): int|null { return $this->assertNullableInt('source_proforma_id'); }

    /**
     * Applied advance amount getter.
     */
    public function getAdvanceAppliedAmount(): string { return $this->assertString('advance_applied_amount'); }

    /**
     * Correction reason getter.
     */
    public function getCorrectionReason(): string|null { return $this->assertNullableString('correction_reason'); }

    /**
     * Correction date getter.
     */
    public function getCorrectionDate(): Carbon|null { return $this->assertNullableCarbon('correction_date'); }

    /**
     * Company snapshot getter.
     *
     * @return array<mixed>|null
     */
    public function getCompanySnapshot(): array|null { return $this->assertNullableArray('company_snapshot'); }

    /**
     * Client snapshot getter.
     *
     * @return array<mixed>|null
     */
    public function getClientSnapshot(): array|null { return $this->assertNullableArray('client_snapshot'); }

    /**
     * Bank snapshot getter.
     *
     * @return array<mixed>|null
     */
    public function getBankSnapshot(): array|null { return $this->assertNullableArray('bank_snapshot'); }

    /**
     * Issued-at getter.
     */
    public function getIssuedAt(): Carbon|null { return $this->assertNullableCarbon('issued_at'); }

    /**
     * Paid-at getter.
     */
    public function getPaidAt(): Carbon|null { return $this->assertNullableCarbon('paid_at'); }

    /**
     * Cancellation timestamp getter.
     */
    public function getCancelledAt(): Carbon|null { return $this->assertNullableCarbon('cancelled_at'); }

    /**
     * Cancelling user id getter.
     */
    public function getCancelledByUserId(): int|null { return $this->assertNullableInt('cancelled_by_user_id'); }

    /**
     * Cancellation reason getter.
     */
    public function getCancellationReason(): string|null { return $this->assertNullableString('cancellation_reason'); }

    /**
     * PDF path getter.
     */
    public function getPdfPath(): string|null { return $this->assertNullableString('pdf_path'); }

    /**
     * PDF generated-at getter.
     */
    public function getPdfGeneratedAt(): Carbon|null { return $this->assertNullableCarbon('pdf_generated_at'); }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo { return $this->belongsTo(Client::class); }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo { return $this->belongsTo(Project::class); }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function correctedInvoice(): BelongsTo { return $this->belongsTo(self::class, 'corrected_invoice_id'); }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function sourceProforma(): BelongsTo { return $this->belongsTo(self::class, 'source_proforma_id'); }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function finalInvoices(): HasMany { return $this->hasMany(self::class, 'source_proforma_id'); }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function creditNotes(): HasMany { return $this->hasMany(self::class, 'corrected_invoice_id')->orderByDesc('issue_date')->orderByDesc('id'); }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cancelledByUser(): BelongsTo { return $this->belongsTo(User::class, 'cancelled_by_user_id'); }

    /**
     * @return HasMany<InvoiceItem, $this>
     */
    public function items(): HasMany { return $this->hasMany(InvoiceItem::class)->orderBy('order_index'); }

    /**
     * @return HasMany<InvoicePayment, $this>
     */
    public function payments(): HasMany { return $this->hasMany(InvoicePayment::class)->orderBy('paid_on')->orderBy('id'); }

    /**
     * @return HasMany<InvoiceAdvanceAllocation, $this>
     */
    public function advanceAllocations(): HasMany { return $this->hasMany(InvoiceAdvanceAllocation::class, 'final_invoice_id'); }

    /**
     * @return HasMany<InvoiceAdvanceAllocation, $this>
     */
    public function proformaAllocations(): HasMany { return $this->hasMany(InvoiceAdvanceAllocation::class, 'proforma_id'); }

    /**
     * @return HasMany<InvoiceAdvanceTaxLine, $this>
     */
    public function advanceTaxLines(): HasMany { return $this->hasMany(InvoiceAdvanceTaxLine::class)->orderByDesc('vat_rate'); }

    /**
     * @return HasMany<InvoiceVatSettlementLine, $this>
     */
    public function vatSettlementLines(): HasMany { return $this->hasMany(InvoiceVatSettlementLine::class)->orderByDesc('vat_rate'); }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'company_id' => 'integer', 'client_id' => 'integer', 'project_id' => 'integer', 'created_by' => 'integer',
            'corrected_invoice_id' => 'integer', 'source_proforma_id' => 'integer', 'cancelled_by_user_id' => 'integer',
            'issue_date' => 'date', 'tax_date' => 'date', 'due_date' => 'date', 'correction_date' => 'date',
            'exchange_rate' => 'decimal:6', 'total_without_vat' => 'decimal:2', 'total_vat' => 'decimal:2', 'total_with_vat' => 'decimal:2', 'advance_applied_amount' => 'decimal:2',
            'company_snapshot' => 'array', 'client_snapshot' => 'array', 'bank_snapshot' => 'array',
            'issued_at' => 'datetime', 'paid_at' => 'date', 'cancelled_at' => 'datetime', 'pdf_generated_at' => 'datetime',
        ];
    }
}
