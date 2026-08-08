<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Thinkycz\LaravelCore\Models\BaseModel;

class InvoiceItem extends BaseModel
{
    /**
     * @param Builder<static> $builder
     */
    public static function querySelect(Builder $builder): void { $builder->getQuery()->select($builder->qualifyColumn('*')); }

    /**
     * @param Builder<static> $builder
     */
    public static function scopeSearch(Builder $builder, string $search): void { $builder->getQuery()->where($builder->qualifyColumn('description'), 'like', '%' . $search . '%'); }

    /**
     * Invoice id getter.
     */
    public function getInvoiceId(): int { return $this->assertInt('invoice_id'); }

    /**
     * Corrected invoice-item id getter.
     */
    public function getCorrectedInvoiceItemId(): int|null { return $this->assertNullableInt('corrected_invoice_item_id'); }

    /**
     * Description getter.
     */
    public function getDescription(): string { return $this->assertString('description'); }

    /**
     * Quantity getter.
     */
    public function getQuantity(): string { return $this->assertString('quantity'); }

    /**
     * Unit getter.
     */
    public function getUnit(): string { return $this->assertString('unit'); }

    /**
     * Unit price getter.
     */
    public function getUnitPriceWithoutVat(): string { return $this->assertString('unit_price_without_vat'); }

    /**
     * VAT rate getter.
     */
    public function getVatRateSnapshot(): string { return $this->assertString('vat_rate_snapshot'); }

    /**
     * Net total getter.
     */
    public function getTotalWithoutVat(): string { return $this->assertString('total_without_vat'); }

    /**
     * VAT total getter.
     */
    public function getTotalVat(): string { return $this->assertString('total_vat'); }

    /**
     * Gross total getter.
     */
    public function getTotalWithVat(): string { return $this->assertString('total_with_vat'); }

    /**
     * Order getter.
     */
    public function getOrderIndex(): int { return $this->assertInt('order_index'); }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }

    /**
     * @return BelongsTo<InvoiceItem, $this>
     */
    public function correctedInvoiceItem(): BelongsTo { return $this->belongsTo(self::class, 'corrected_invoice_item_id'); }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invoice_id' => 'integer', 'corrected_invoice_item_id' => 'integer', 'quantity' => 'decimal:3', 'unit_price_without_vat' => 'decimal:2',
            'vat_rate_snapshot' => 'decimal:2', 'total_without_vat' => 'decimal:2', 'total_vat' => 'decimal:2',
            'total_with_vat' => 'decimal:2', 'order_index' => 'integer',
        ];
    }
}
