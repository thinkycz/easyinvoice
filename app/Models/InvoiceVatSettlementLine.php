<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Thinkycz\LaravelCore\Models\BaseModel;

class InvoiceVatSettlementLine extends BaseModel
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
        $builder->getQuery()->where($builder->qualifyColumn('vat_rate'), $search);
    }

    /**
     * Company id getter.
     */
    public function getCompanyId(): int { return $this->assertInt('company_id'); }

    /**
     * Invoice id getter.
     */
    public function getInvoiceId(): int { return $this->assertInt('invoice_id'); }

    /**
     * VAT-rate getter.
     */
    public function getVatRate(): string { return $this->assertString('vat_rate'); }

    /**
     * Supply-base getter.
     */
    public function getSupplyBaseAmount(): string { return $this->assertString('supply_base_amount'); }

    /**
     * Supply-VAT getter.
     */
    public function getSupplyVatAmount(): string { return $this->assertString('supply_vat_amount'); }

    /**
     * Supply-gross getter.
     */
    public function getSupplyGrossAmount(): string { return $this->assertString('supply_gross_amount'); }

    /**
     * Advance-base getter.
     */
    public function getAdvanceBaseAmount(): string { return $this->assertString('advance_base_amount'); }

    /**
     * Advance-VAT getter.
     */
    public function getAdvanceVatAmount(): string { return $this->assertString('advance_vat_amount'); }

    /**
     * Advance-gross getter.
     */
    public function getAdvanceGrossAmount(): string { return $this->assertString('advance_gross_amount'); }

    /**
     * Difference-base getter.
     */
    public function getDifferenceBaseAmount(): string { return $this->assertString('difference_base_amount'); }

    /**
     * Difference-VAT getter.
     */
    public function getDifferenceVatAmount(): string { return $this->assertString('difference_vat_amount'); }

    /**
     * Difference-gross getter.
     */
    public function getDifferenceGrossAmount(): string { return $this->assertString('difference_gross_amount'); }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'company_id' => 'integer', 'invoice_id' => 'integer',
            'supply_base_amount' => 'decimal:2', 'supply_vat_amount' => 'decimal:2', 'supply_gross_amount' => 'decimal:2',
            'advance_base_amount' => 'decimal:2', 'advance_vat_amount' => 'decimal:2', 'advance_gross_amount' => 'decimal:2',
            'difference_base_amount' => 'decimal:2', 'difference_vat_amount' => 'decimal:2', 'difference_gross_amount' => 'decimal:2',
        ];
    }
}
