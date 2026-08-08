<?php

declare(strict_types=1);

namespace App\Enums;

enum InvoicePaymentSourceEnum: string
{
    case MANUAL = 'manual';

    case MARK_PAID = 'mark_paid';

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
