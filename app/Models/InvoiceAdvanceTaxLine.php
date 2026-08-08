<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Thinkycz\LaravelCore\Models\BaseModel;

class InvoiceAdvanceTaxLine extends BaseModel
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
     * Base-amount getter.
     */
    public function getBaseAmount(): string { return $this->assertString('base_amount'); }

    /**
     * VAT-amount getter.
     */
    public function getVatAmount(): string { return $this->assertString('vat_amount'); }

    /**
     * Gross-amount getter.
     */
    public function getGrossAmount(): string { return $this->assertString('gross_amount'); }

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
            'company_id' => 'integer', 'invoice_id' => 'integer', 'base_amount' => 'decimal:2',
            'vat_amount' => 'decimal:2', 'gross_amount' => 'decimal:2',
        ];
    }
}
