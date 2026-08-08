<?php

declare(strict_types=1);

namespace App\Enums;

enum InvoiceEmailStatusEnum: string
{
    case QUEUED = 'queued';

    case SENT = 'sent';

    case FAILED = 'failed';

    case CANCELLED = 'cancelled';

    /**
     * Return scalar values for validation and transport contracts.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return \array_column(self::cases(), 'value');
    }
}
