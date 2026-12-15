<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Thinkycz\LaravelCore\Models\BaseModel;

class Company extends BaseModel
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
                ->where($builder->qualifyColumn('legal_name'), 'like', '%' . $search . '%')
                ->orWhere($builder->qualifyColumn('registration_number'), 'like', '%' . $search . '%');
        });
    }

    /**
     * PDF language is independent of the operator's interface locale.
     */
    public function getDocumentLanguage(): string {return $this->assertNullableString('document_language') ?? 'cs'; }

    /**
     * Bank identifier for international transfers to the Czech account.
     */
    public function getBic(): string|null {return $this->assertNullableString('bic'); }

    /**
     * Register, authority and file reference printed on new invoices.
     */
    public function getRegisterEntry(): string|null {return $this->assertNullableString('register_entry'); }

    /**
     * Legal name getter.
     */
    public function getLegalName(): string
    {
        return $this->assertString('legal_name');
    }

    /**
     * Display name getter.
     */
    public function getDisplayName(): string|null
    {
        return $this->assertNullableString('display_name');
    }

    /**
     * Registration number getter.
     */
    public function getRegistrationNumber(): string|null
    {
        return $this->assertNullableString('registration_number');
    }

    /**
     * VAT number getter.
     */
    public function getVatNumber(): string|null
    {
        return $this->assertNullableString('vat_number');
    }

    /**
     * VAT payer getter.
     */
    public function isVatPayer(): bool
    {
        return $this->assertBool('is_vat_payer');
    }

    /**
     * Street getter.
     */
    public function getStreet(): string
    {
        return $this->assertString('street');
    }

    /**
     * City getter.
     */
    public function getCity(): string
    {
        return $this->assertString('city');
    }

    /**
     * Postal code getter.
     */
    public function getPostalCode(): string
    {
        return $this->assertString('postal_code');
    }

    /**
     * Country code getter.
     */
    public function getCountryCode(): string
    {
        return $this->assertString('country_code');
    }

    /**
     * Email getter.
     */
    public function getEmail(): string
    {
        return $this->assertString('email');
    }

    /**
     * Phone getter.
     */
    public function getPhone(): string|null
    {
        return $this->assertNullableString('phone');
    }

    /**
     * Bank account getter.
     */
    public function getBankAccount(): string
    {
        return $this->assertString('bank_account');
    }

    /**
     * Bank code getter.
     */
    public function getBankCode(): string
    {
        return $this->assertString('bank_code');
    }

    /**
     * Default due-days getter.
     */
    public function getDefaultDueDays(): int
    {
        return $this->assertInt('default_due_days');
    }

    /**
     * Members relationship.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * Clients relationship.
     *
     * @return HasMany<Client, $this>
     */
    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /**
     * Projects relationship.
     *
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * Invoices relationship.
     *
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_vat_payer' => 'boolean',
            'default_due_days' => 'integer',
        ];
    }
}
