<?php

declare(strict_types=1);

namespace App\Enums;

enum InvoicePaymentStateEnum: string
{
    case UNPAID = 'unpaid';

    case PARTIAL = 'partial';

    case SETTLED = 'settled';

    case OVERPAID = 'overpaid';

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
