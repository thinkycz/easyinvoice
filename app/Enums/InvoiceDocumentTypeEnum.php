<?php

declare(strict_types=1);

namespace App\Enums;

enum InvoiceDocumentTypeEnum: string
{
    case INVOICE = 'invoice';

    case PROFORMA = 'proforma';

    case CREDIT_NOTE = 'credit_note';

    case ADVANCE_TAX_DOCUMENT = 'advance_tax_document';

    case ADVANCE_TAX_CORRECTION = 'advance_tax_correction';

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
