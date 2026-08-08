<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InvoiceSequenceTypeEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Thinkycz\LaravelCore\Models\BaseModel;

class InvoiceSequence extends BaseModel
{
    /**
     * @param Builder<static> $builder
     */
    public static function querySelect(Builder $builder): void { $builder->getQuery()->select($builder->qualifyColumn('*')); }

    /**
     * @param Builder<static> $builder
     */
    public static function scopeSearch(Builder $builder, string $search): void { $builder->getQuery()->where($builder->qualifyColumn('period'), $search); }

    /**
     * Company id getter.
     */
    public function getCompanyId(): int { return $this->assertInt('company_id'); }

    /**
     * Sequence type getter.
     */
    public function getSequenceType(): InvoiceSequenceTypeEnum { return InvoiceSequenceTypeEnum::from($this->assertString('sequence_type')); }

    /**
     * Period getter.
     */
    public function getPeriod(): string { return $this->assertString('period'); }

    /**
     * Last number getter.
     */
    public function getLastNumber(): int { return $this->assertInt('last_number'); }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }

    /**
     * @return array<string, string>
     */
    protected function casts(): array { return ['company_id' => 'integer', 'last_number' => 'integer']; }
}
