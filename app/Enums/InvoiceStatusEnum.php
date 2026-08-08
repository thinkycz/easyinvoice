<?php

declare(strict_types=1);

namespace App\Enums;

enum InvoiceStatusEnum: string
{
    case DRAFT = 'draft';

    case ISSUED = 'issued';

    case PAID = 'paid';

    case CANCELLED = 'cancelled';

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
