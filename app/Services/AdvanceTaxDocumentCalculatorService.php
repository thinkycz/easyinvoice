<?php

declare(strict_types=1);

namespace App\Services;

use Brick\Math\BigInteger;
use InvalidArgumentException;

class AdvanceTaxDocumentCalculatorService
{
    /**
     * Allocate one gross payment across immutable VAT buckets.
     *
     * @param list<array{vat_rate:string,gross_amount:string,remaining_base_cents?:int}> $buckets
     *
     * @return array{lines:list<array{vat_rate:string,base_amount:string,vat_amount:string,gross_amount:string}>,totals:array{base_amount:string,vat_amount:string,gross_amount:string}}
     */
    public function calculate(array $buckets, string $paymentAmount): array
    {
        $paymentCents = $this->toCents($paymentAmount);
        if ($paymentCents <= 0 || $buckets === []) {
            throw new InvalidArgumentException('Advance payment and VAT buckets must be positive.');
        }

        $prepared = [];
        $sourceGrossCents = 0;
        foreach ($buckets as $index => $bucket) {
            $vatRate = (string) (int) $bucket['vat_rate'];
            if (!\in_array($vatRate, ['21', '12', '0'], true)) {
                throw new InvalidArgumentException('Unsupported VAT rate.');
            }
            $grossCents = $this->toCents($bucket['gross_amount']);
            if ($grossCents < 0) {
                throw new InvalidArgumentException('VAT bucket cannot be negative.');
            }
            $prepared[] = [
                'index' => $index,
                'vat_rate' => $vatRate,
                'source_gross_cents' => $grossCents,
                'allocated_gross_cents' => 0,
                'remainder' => 0,
            ];
            $sourceGrossCents += $grossCents;
        }
        if ($sourceGrossCents === 0) {
            throw new InvalidArgumentException('VAT bucket total must be positive.');
        }

        $allocatedCents = 0;
        $allocatedBuckets = [];
        foreach ($prepared as $bucket) {
            [$quotient, $remainder] = BigInteger::of($paymentCents)->multipliedBy($bucket['source_gross_cents'])
                ->quotientAndRemainder($sourceGrossCents);
            $allocatedGrossCents = $quotient->toInt();
            $allocatedBuckets[] = [
                'index' => $bucket['index'],
                'vat_rate' => $bucket['vat_rate'],
                'source_gross_cents' => $bucket['source_gross_cents'],
                'allocated_gross_cents' => $allocatedGrossCents,
                'remainder' => $remainder->toInt(),
            ];
            $allocatedCents += $allocatedGrossCents;
        }
        $prepared = $allocatedBuckets;

        $remainderOrder = \array_keys($prepared);
        \usort($remainderOrder, static function (int $left, int $right) use ($prepared): int {
            return [$prepared[$right]['remainder'], -$prepared[$right]['index']]
                <=> [$prepared[$left]['remainder'], -$prepared[$left]['index']];
        });
        $extraCents = \array_fill(0, \count($prepared), 0);
        for ($remaining = $paymentCents - $allocatedCents, $offset = 0; $remaining > 0; $remaining--, $offset++) {
            ++$extraCents[$remainderOrder[$offset]];
        }

        $lines = [];
        $baseTotal = 0;
        $vatTotal = 0;
        foreach ($prepared as $index => $bucket) {
            $grossCents = $bucket['allocated_gross_cents'] + $extraCents[$index];
            $divisor = 100 + (int) $bucket['vat_rate'];
            $remainingBase = $buckets[$index]['remaining_base_cents'] ?? null;
            if ($remainingBase === null) {
                $baseCents = $this->roundedBase($grossCents, $divisor);
            } else {
                // Refund the change in the remaining base so split returns cannot accumulate rounding errors.
                $remainingGross = $bucket['source_gross_cents'] - $grossCents;
                $baseCents = \min($grossCents, \max(0, $remainingBase - $this->roundedBase($remainingGross, $divisor)));
            }
            $vatCents = $grossCents - $baseCents;
            $lines[] = [
                'vat_rate' => $bucket['vat_rate'],
                'base_amount' => $this->formatCents($baseCents),
                'vat_amount' => $this->formatCents($vatCents),
                'gross_amount' => $this->formatCents($grossCents),
            ];
            $baseTotal += $baseCents;
            $vatTotal += $vatCents;
        }

        return [
            'lines' => $lines,
            'totals' => [
                'base_amount' => $this->formatCents($baseTotal),
                'vat_amount' => $this->formatCents($vatTotal),
                'gross_amount' => $this->formatCents($paymentCents),
            ],
        ];
    }

    /**
     * Round one VAT-inclusive amount to its net value in cents.
     */
    protected function roundedBase(int $grossCents, int $divisor): int
    {
        return \intdiv(($grossCents * 100) + \intdiv($divisor, 2), $divisor);
    }

    /**
     * Convert an unsigned currency decimal to cents.
     */
    protected function toCents(string $amount): int
    {
        if (\preg_match('/^\\d+(?:\\.\\d{1,2})?$/', $amount) !== 1) {
            throw new InvalidArgumentException('Invalid currency amount.');
        }
        [$whole, $fraction] = \array_pad(\explode('.', $amount, 2), 2, '');

        return ((int) $whole * 100) + (int) \mb_str_pad($fraction, 2, '0');
    }

    /**
     * Format cents as a currency decimal.
     */
    protected function formatCents(int $cents): string
    {
        return \intdiv($cents, 100) . '.' . \mb_str_pad((string) ($cents % 100), 2, '0', \STR_PAD_LEFT);
    }
}
