<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceSequenceTypeEnum;
use App\Models\Company;
use App\Models\InvoiceSequence;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

class InvoiceNumberService
{
    /**
     * Allocate the next company/month number inside the caller's transaction.
     */
    public function allocate(Company $company, Carbon $issueDate, InvoiceSequenceTypeEnum $type): string
    {
        $sequence = Typer::assertInstance(
            InvoiceSequence::query()->firstOrCreate(
                ['company_id' => $company->getKey(), 'sequence_type' => $type->value, 'period' => $issueDate->format('Ym')],
                ['last_number' => 0],
            ),
            InvoiceSequence::class,
        );
        $sequence = Typer::assertInstance(InvoiceSequence::query()->whereKey($sequence->getKey())->lockForUpdate()->firstOrFail(), InvoiceSequence::class);
        $next = $sequence->getLastNumber() + 1;
        if ($next > 999) { throw new ConflictHttpException('The monthly document sequence is exhausted.'); }
        $sequence->update(['last_number' => $next]);
        $base = $issueDate->format('ym') . \mb_str_pad((string) $next, 3, '0', \STR_PAD_LEFT);

        return $type === InvoiceSequenceTypeEnum::PROFORMA ? '9' . $base : $base;
    }
}
