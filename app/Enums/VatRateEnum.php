<?php

declare(strict_types=1);

namespace App\Enums;

enum VatRateEnum: string
{
    case STANDARD = '21.00';

    case REDUCED = '12.00';

    case ZERO = '0.00';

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
