<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Thinkycz\LaravelCore\Models\BaseModel;

class Client extends BaseModel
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
            $query->getQuery()
                ->where($builder->qualifyColumn('name'), 'like', '%' . $search . '%')
                ->orWhere($builder->qualifyColumn('registration_number'), 'like', '%' . $search . '%');
        });
    }

    /**
     * Scope company id.
     *
     * @param Builder<static> $builder
     */
    public static function scopeCompanyId(Builder $builder, int $companyId): void
    {
        $builder->getQuery()->where($builder->qualifyColumn('company_id'), $companyId);
    }

    /**
     * Name getter.
     */
    public function getName(): string { return $this->assertString('name'); }

    /**
     * Company id getter.
     */
    public function getCompanyId(): int { return $this->assertInt('company_id'); }

    /**
     * Registration number getter.
     */
    public function getRegistrationNumber(): string|null { return $this->assertNullableString('registration_number'); }

    /**
     * VAT number getter.
     */
    public function getVatNumber(): string|null { return $this->assertNullableString('vat_number'); }

    /**
     * Street getter.
     */
    public function getStreet(): string { return $this->assertString('street'); }

    /**
     * City getter.
     */
    public function getCity(): string { return $this->assertString('city'); }

    /**
     * Postal code getter.
     */
    public function getPostalCode(): string { return $this->assertString('postal_code'); }

    /**
     * Country code getter.
     */
    public function getCountryCode(): string { return $this->assertString('country_code'); }

    /**
     * Email getter.
     */
    public function getEmail(): string|null { return $this->assertNullableString('email'); }

    /**
     * Phone getter.
     */
    public function getPhone(): string|null { return $this->assertNullableString('phone'); }

    /**
     * Payment due days getter.
     */
    public function getPaymentDueDays(): int|null { return $this->assertNullableInt('payment_due_days'); }

    /**
     * Notes getter.
     */
    public function getNotes(): string|null { return $this->assertNullableString('notes'); }

    /**
     * Archived at getter.
     */
    public function getArchivedAt(): Carbon|null { return $this->assertNullableCarbon('archived_at'); }

    /**
     * Company relationship.
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }

    /**
     * Projects relationship.
     *
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany { return $this->hasMany(Project::class); }

    /**
     * Invoices relationship.
     *
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany { return $this->hasMany(Invoice::class); }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['company_id' => 'integer', 'payment_due_days' => 'integer', 'archived_at' => 'datetime'];
    }
}
