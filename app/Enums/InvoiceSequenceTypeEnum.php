<?php

declare(strict_types=1);

namespace App\Enums;

enum InvoiceSequenceTypeEnum: string
{
    case OFFICIAL = 'official';

    case PROFORMA = 'proforma';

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
