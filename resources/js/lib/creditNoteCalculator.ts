import { calculateInvoicePreview } from '@/lib/invoiceCalculator';
import type { InvoiceItem } from '@/types';

export const calculateCreditNotePreview = (
    items: InvoiceItem[],
    isVatPayer: boolean,
) => {
    const totals = calculateInvoicePreview(items, isVatPayer);

    return {
        withoutVat: -totals.withoutVat,
        vat: -totals.vat,
        withVat: -totals.withVat,
    };
};
