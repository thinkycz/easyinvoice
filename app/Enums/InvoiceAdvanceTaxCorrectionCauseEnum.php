<?php

declare(strict_types=1);

namespace App\Enums;

enum InvoiceAdvanceTaxCorrectionCauseEnum: string
{
    case PAYMENT_REVERSAL = 'payment_reversal';

    case REFUND = 'refund';

    case REFUND_REVERSAL = 'refund_reversal';

    /**
     * Get possible values.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return \array_column(self::cases(), 'value');
    }
}
