<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InvoiceEmailStatusEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Thinkycz\LaravelCore\Models\BaseModel;

class InvoiceEmailDelivery extends BaseModel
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
        $builder->getQuery()->where(static function (Builder $query) use ($builder, $search): void {
            $query->getQuery()->where($builder->qualifyColumn('recipient'), 'like', '%' . $search . '%')
                ->orWhere($builder->qualifyColumn('subject'), 'like', '%' . $search . '%');
        });
    }

    /**
     * Company-id getter.
     */
    public function getCompanyId(): int
    {
        return $this->assertInt('company_id');
    }

    /**
     * Invoice-id getter.
     */
    public function getInvoiceId(): int
    {
        return $this->assertInt('invoice_id');
    }

    /**
     * Initiating-user-id getter.
     */
    public function getSentByUserId(): int
    {
        return $this->assertInt('sent_by_user_id');
    }

    /**
     * Recipient getter.
     */
    public function getRecipient(): string
    {
        return $this->assertString('recipient');
    }

    /**
     * Reply-to getter.
     */
    public function getReplyTo(): string
    {
        return $this->assertString('reply_to');
    }

    /**
     * Subject getter.
     */
    public function getSubject(): string
    {
        return $this->assertString('subject');
    }

    /**
     * Message-body getter.
     */
    public function getBody(): string
    {
        return $this->assertString('body');
    }

    /**
     * Status getter.
     */
    public function getStatus(): InvoiceEmailStatusEnum
    {
        return InvoiceEmailStatusEnum::from($this->assertString('status'));
    }

    /**
     * Queued-at getter.
     */
    public function getQueuedAt(): Carbon
    {
        return $this->assertCarbon('queued_at');
    }

    /**
     * Sent-at getter.
     */
    public function getSentAt(): Carbon|null
    {
        return $this->assertNullableCarbon('sent_at');
    }

    /**
     * Failed-at getter.
     */
    public function getFailedAt(): Carbon|null
    {
        return $this->assertNullableCarbon('failed_at');
    }

    /**
     * Cancellation timestamp getter.
     */
    public function getCancelledAt(): Carbon|null
    {
        return $this->assertNullableCarbon('cancelled_at');
    }

    /**
     * Transport-message-id getter.
     */
    public function getTransportMessageId(): string|null
    {
        return $this->assertNullableString('transport_message_id');
    }

    /**
     * Safe failure-summary getter.
     */
    public function getFailureSummary(): string|null
    {
        return $this->assertNullableString('failure_summary');
    }

    /**
     * Company relationship.
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Invoice relationship.
     *
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * Initiating-user relationship.
     *
     * @return BelongsTo<User, $this>
     */
    public function sentByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_user_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'invoice_id' => 'integer',
            'sent_by_user_id' => 'integer',
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }
}
