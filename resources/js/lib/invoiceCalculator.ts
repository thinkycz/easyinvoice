import type { InvoiceItem } from '@/types';

export interface InvoicePreview {
    withoutVat: number;
    vat: number;
    withVat: number;
}

/** Scale validated quantities and unit prices like InvoiceCalculatorService. */
function scaled(value: string | number, scale: number): bigint {
    const text = String(value).trim();
    if (!/^\d{0,14}(\.\d*)?$/.test(text)) return BigInt(0);
    const [whole, fraction = ''] = text.split('.');
    return BigInt(whole + fraction.slice(0, scale).padEnd(scale, '0'));
}

export function calculateInvoicePreview(
    items: InvoiceItem[],
    isVatPayer: boolean,
): InvoicePreview {
    let net = BigInt(0),
        vat = BigInt(0);
    for (const item of items) {
        const quantity = scaled(item.quantity, 3);
        const price = scaled(item.unit_price_without_vat, 2);
        const line = (quantity * price + BigInt(500)) / BigInt(1000);
        net += line;
        if (isVatPayer)
            vat +=
                (line * scaled(item.vat_rate, 2) + BigInt(5000)) /
                BigInt(10000);
    }
    return {
        withoutVat: Number(net) / 100,
        vat: Number(vat) / 100,
        withVat: Number(net + vat) / 100,
    };
}

/** Convert once to a representable net unit price before sending to the server. */
export function adjustedUnitPrice(
    price: string,
    rate: string,
    includesVat: boolean,
    discount: string,
    percent: boolean,
): string | null {
    if (
        !/^\d{1,9}(\.\d{1,2})?$/.test(price) ||
        !/^\d{1,9}(\.\d{1,2})?$/.test(discount)
    )
        return null;
    const original = scaled(price, 2),
        reduction = scaled(discount, 2),
        basis = BigInt(10000);
    if (percent ? reduction > basis : reduction > original) return null;
    const amount = percent
        ? original * (basis - reduction)
        : (original - reduction) * basis;
    const divisor = basis + (includesVat ? scaled(rate, 2) : BigInt(0));
    const cents = (amount + divisor / BigInt(2)) / divisor;
    if (cents > BigInt(10000000000)) return null;
    return (
        (cents / BigInt(100)).toString() +
        '.' +
        (cents % BigInt(100)).toString().padStart(2, '0')
    );
}
