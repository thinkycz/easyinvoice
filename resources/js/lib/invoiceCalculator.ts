import type { InvoiceItem } from '@/types';

export interface InvoicePreview {
    withoutVat: number;
    vat: number;
    withVat: number;
}

export function calculateInvoicePreview(
    items: InvoiceItem[],
    isVatPayer: boolean,
): InvoicePreview {
    return items.reduce(
        (totals, item) => {
            const net =
                Math.round(
                    Number(item.quantity || 0) *
                        Number(item.unit_price_without_vat || 0) *
                        100,
                ) / 100;
            const vat =
                Math.round(net * (isVatPayer ? Number(item.vat_rate) : 0)) /
                100;
            return {
                withoutVat: totals.withoutVat + net,
                vat: totals.vat + vat,
                withVat: totals.withVat + net + vat,
            };
        },
        { withoutVat: 0, vat: 0, withVat: 0 },
    );
}
