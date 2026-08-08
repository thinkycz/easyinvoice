import { describe, expect, it } from 'vitest';
import { calculateInvoicePreview } from '@/lib/invoiceCalculator';

describe('invoice calculator preview', () => {
    it('matches the shared mixed-rate server fixture', () => {
        const items = [
            {
                description: 'A',
                quantity: '0.333',
                unit: 'ks',
                unit_price_without_vat: '10.00',
                vat_rate: '21.00',
            },
            {
                description: 'B',
                quantity: '1.000',
                unit: 'ks',
                unit_price_without_vat: '100.00',
                vat_rate: '12.00',
            },
        ];

        expect(calculateInvoicePreview(items, true)).toEqual({
            withoutVat: 103.33,
            vat: 12.7,
            withVat: 116.03,
        });
        expect(calculateInvoicePreview(items, false).vat).toBe(0);
    });
});
