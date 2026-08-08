<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProjectStatusEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Thinkycz\LaravelCore\Models\BaseModel;

class Project extends BaseModel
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
            $query->getQuery()->where($builder->qualifyColumn('name'), 'like', '%' . $search . '%')
                ->orWhere($builder->qualifyColumn('project_number'), 'like', '%' . $search . '%');
        });
    }

    /**
     * @param Builder<static> $builder
     */
    public static function scopeCompanyId(Builder $builder, int $companyId): void { $builder->getQuery()->where($builder->qualifyColumn('company_id'), $companyId); }

    /**
     * Name getter.
     */
    public function getName(): string { return $this->assertString('name'); }

    /**
     * Company id getter.
     */
    public function getCompanyId(): int { return $this->assertInt('company_id'); }

    /**
     * Client id getter.
     */
    public function getClientId(): int { return $this->assertInt('client_id'); }

    /**
     * Project number getter.
     */
    public function getProjectNumber(): string|null { return $this->assertNullableString('project_number'); }

    /**
     * Contract number getter.
     */
    public function getContractNumber(): string|null { return $this->assertNullableString('contract_number'); }

    /**
     * Hourly rate getter.
     */
    public function getHourlyRate(): string|null { return $this->assertNullableString('hourly_rate'); }

    /**
     * Payment due days getter.
     */
    public function getPaymentDueDays(): int|null { return $this->assertNullableInt('payment_due_days'); }

    /**
     * Status getter.
     */
    public function getStatus(): ProjectStatusEnum { return ProjectStatusEnum::from($this->assertString('status')); }

    /**
     * Notes getter.
     */
    public function getNotes(): string|null { return $this->assertNullableString('notes'); }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo { return $this->belongsTo(Client::class); }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany { return $this->hasMany(Invoice::class); }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['company_id' => 'integer', 'client_id' => 'integer', 'hourly_rate' => 'decimal:2', 'payment_due_days' => 'integer'];
    }
}
