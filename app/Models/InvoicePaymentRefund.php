<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Thinkycz\LaravelCore\Models\BaseModel;

class InvoicePaymentRefund extends BaseModel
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
        $builder->getQuery()->where(static function (Builder $query) use ($builder, $search): void {
            $query->getQuery()->where($builder->qualifyColumn('reason'), 'like', '%' . $search . '%')
                ->orWhere($builder->qualifyColumn('reference'), 'like', '%' . $search . '%')
                ->orWhere($builder->qualifyColumn('note'), 'like', '%' . $search . '%');
        });
    }

    /**
     * Company id getter.
     */
    public function getCompanyId(): int { return $this->assertInt('company_id'); }

    /**
     * Proforma id getter.
     */
    public function getInvoiceId(): int { return $this->assertInt('invoice_id'); }

    /**
     * Payment id getter.
     */
    public function getInvoicePaymentId(): int { return $this->assertInt('invoice_payment_id'); }

    /**
     * Recording user id getter.
     */
    public function getRecordedByUserId(): int { return $this->assertInt('recorded_by_user_id'); }

    /**
     * Amount getter.
     */
    public function getAmount(): string { return $this->assertString('amount'); }

    /**
     * Refund date getter.
     */
    public function getRefundedOn(): Carbon { return $this->assertCarbon('refunded_on'); }

    /**
     * Reason getter.
     */
    public function getReason(): string { return $this->assertString('reason'); }

    /**
     * Reference getter.
     */
    public function getReference(): string|null { return $this->assertNullableString('reference'); }

    /**
     * Note getter.
     */
    public function getNote(): string|null { return $this->assertNullableString('note'); }

    /**
     * Reversal timestamp getter.
     */
    public function getReversedAt(): Carbon|null { return $this->assertNullableCarbon('reversed_at'); }

    /**
     * Reversing user id getter.
     */
    public function getReversedByUserId(): int|null { return $this->assertNullableInt('reversed_by_user_id'); }

    /**
     * Reversal reason getter.
     */
    public function getReversalReason(): string|null { return $this->assertNullableString('reversal_reason'); }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }

    /**
     * @return BelongsTo<InvoicePayment, $this>
     */
    public function invoicePayment(): BelongsTo { return $this->belongsTo(InvoicePayment::class); }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedByUser(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by_user_id'); }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reversedByUser(): BelongsTo { return $this->belongsTo(User::class, 'reversed_by_user_id'); }

    /**
     * @return HasMany<InvoiceAdvanceTaxCorrection, $this>
     */
    public function advanceTaxCorrections(): HasMany { return $this->hasMany(InvoiceAdvanceTaxCorrection::class); }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'company_id' => 'integer', 'invoice_id' => 'integer', 'invoice_payment_id' => 'integer',
            'recorded_by_user_id' => 'integer', 'amount' => 'decimal:2', 'refunded_on' => 'date',
            'reversed_at' => 'datetime', 'reversed_by_user_id' => 'integer',
        ];
    }
}
