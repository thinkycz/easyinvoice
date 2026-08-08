<?php

declare(strict_types=1);

namespace App\Enums;

enum ProjectStatusEnum: string
{
    case ACTIVE = 'active';

    case PAUSED = 'paused';

    case CLOSED = 'closed';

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
