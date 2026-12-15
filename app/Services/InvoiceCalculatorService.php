<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use Thinkycz\LaravelCore\Support\Thrower;
use Thinkycz\LaravelCore\Support\Typer;

class InvoiceCalculatorService
{
    /**
     * Calculate authoritative invoice line and header totals.
     *
     * @param list<array{description:string, quantity:string, unit:string, unit_price_without_vat:string, vat_rate:string}> $items
     *
     * @return array{items:list<array{description:string,quantity:string,unit:string,unit_price_without_vat:string,vat_rate_snapshot:string,total_without_vat:string,total_vat:string,total_with_vat:string,order_index:int}>,totals:array{without_vat:string,vat:string,with_vat:string}}
     */
    public function calculate(array $items, bool $isVatPayer): array
    {
        $calculated = [];
        $totalNetCents = 0;
        $totalVatCents = 0;

        foreach ($items as $index => $item) {
            $quantityThousandths = $this->toScaledInteger($item['quantity'], 3);
            $unitPriceCents = $this->toScaledInteger($item['unit_price_without_vat'], 2);
            $rateHundredths = $isVatPayer ? $this->toScaledInteger($item['vat_rate'], 2) : 0;
            if ($quantityThousandths > 0 && $unitPriceCents > \intdiv(99999999999999499, $quantityThousandths)){$this->rejectOverflow(); }
            $lineNetCents = $this->divideHalfUp($quantityThousandths * $unitPriceCents, 1000);
            $lineVatCents = $this->divideHalfUp($lineNetCents * $rateHundredths, 10000);
            $lineGrossCents = $lineNetCents + $lineVatCents;

            $totalNetCents += $lineNetCents;
            $totalVatCents += $lineVatCents;
            if ($totalNetCents + $totalVatCents > 99999999999999){$this->rejectOverflow(); }

            $calculated[] = [
                'description' => $item['description'],
                'quantity' => $this->formatScaled($quantityThousandths, 3),
                'unit' => $item['unit'],
                'unit_price_without_vat' => $this->formatScaled($unitPriceCents, 2),
                'vat_rate_snapshot' => $this->formatScaled($rateHundredths, 2),
                'total_without_vat' => $this->formatScaled($lineNetCents, 2),
                'total_vat' => $this->formatScaled($lineVatCents, 2),
                'total_with_vat' => $this->formatScaled($lineGrossCents, 2),
                'order_index' => $index,
            ];
        }

        return [
            'items' => $calculated,
            'totals' => [
                'without_vat' => $this->formatScaled($totalNetCents, 2),
                'vat' => $this->formatScaled($totalVatCents, 2),
                'with_vat' => $this->formatScaled($totalNetCents + $totalVatCents, 2),
            ],
        ];
    }

    /**
     * Convert a non-negative decimal string to an integer scale without floating point.
     */
    protected function toScaledInteger(string $value, int $scale): int
    {
        $normalized = \mb_trim($value);

        if (\preg_match('/^\\d+(?:\\.\\d+)?$/', $normalized) !== 1) {
            throw new InvalidArgumentException('Invalid decimal value.');
        }

        [$whole, $fraction] = \array_pad(\explode('.', $normalized, 2), 2, '');
        $fraction = \mb_str_pad(\mb_substr($fraction, 0, $scale), $scale, '0');

        return ((int) $whole * $this->factor($scale)) + (int) $fraction;
    }

    /**
     * Divide a non-negative integer using half-up rounding.
     */
    protected function divideHalfUp(int $numerator, int $denominator): int
    {
        return \intdiv($numerator + \intdiv($denominator, 2), $denominator);
    }

    /**
     * Format a scaled integer as a decimal string.
     */
    protected function formatScaled(int $value, int $scale): string
    {
        $factor = $this->factor($scale);

        return \intdiv($value, $factor) . '.' . \mb_str_pad((string) ($value % $factor), $scale, '0', \STR_PAD_LEFT);
    }

    /**
     * Resolve one of the supported decimal factors.
     */
    protected function factor(int $scale): int
    {
        return match ($scale) {
            2 => 100,
            3 => 1000,
            default => throw new InvalidArgumentException('Unsupported decimal scale.'),
        };
    }

    /**
     * Reject totals that cannot be persisted in DECIMAL(14,2).
     */
    private function rejectOverflow(): never
    {
        Thrower::default()->message('items', Typer::assertString(\__('Invoice total exceeds the supported amount.')))->throw();
    }
}
