<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InvoicePaymentSourceEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Thinkycz\LaravelCore\Models\BaseModel;

class InvoicePayment extends BaseModel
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
     * Search reference, variable symbol, and note fields.
     *
     * @param Builder<static> $builder
     */
    public static function scopeSearch(Builder $builder, string $search): void
    {
        $builder->getQuery()->where(static function (Builder $query) use ($builder, $search): void {
            $query->getQuery()->where($builder->qualifyColumn('variable_symbol'), 'like', '%' . $search . '%')
                ->orWhere($builder->qualifyColumn('reference'), 'like', '%' . $search . '%')
                ->orWhere($builder->qualifyColumn('note'), 'like', '%' . $search . '%');
        });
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
     * Recording user id getter.
     */
    public function getRecordedByUserId(): int { return $this->assertInt('recorded_by_user_id'); }

    /**
     * Payment amount getter.
     */
    public function getAmount(): string { return $this->assertString('amount'); }

    /**
     * Payment date getter.
     */
    public function getPaidOn(): Carbon { return $this->assertCarbon('paid_on'); }

    /**
     * Payment source getter.
     */
    public function getSource(): InvoicePaymentSourceEnum { return InvoicePaymentSourceEnum::from($this->assertString('source')); }

    /**
     * Variable-symbol getter.
     */
    public function getVariableSymbol(): string|null { return $this->assertNullableString('variable_symbol'); }

    /**
     * External-reference getter.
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
     * Reversal-reason getter.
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
     * @return BelongsTo<User, $this>
     */
    public function recordedByUser(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by_user_id'); }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reversedByUser(): BelongsTo { return $this->belongsTo(User::class, 'reversed_by_user_id'); }

    /**
     * @return HasMany<InvoiceAdvanceAllocation, $this>
     */
    public function advanceAllocations(): HasMany { return $this->hasMany(InvoiceAdvanceAllocation::class); }

    /**
     * @return HasMany<InvoicePaymentRefund, $this>
     */
    public function refunds(): HasMany { return $this->hasMany(InvoicePaymentRefund::class); }

    /**
     * Get attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'company_id' => 'integer', 'invoice_id' => 'integer', 'recorded_by_user_id' => 'integer',
            'amount' => 'decimal:2', 'paid_on' => 'date', 'reversed_at' => 'datetime', 'reversed_by_user_id' => 'integer',
        ];
    }
}
