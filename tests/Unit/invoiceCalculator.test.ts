import { describe, expect, it } from 'vitest';
import {
    adjustedUnitPrice,
    calculateInvoicePreview,
} from '@/lib/invoiceCalculator';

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

it('rounds half-cent quantities before tax, including a binary floating point boundary', () => {
    const line = {
        description: 'Work',
        unit: 'h',
        quantity: '1.005',
        unit_price_without_vat: '1.00',
        vat_rate: '21.00',
    };
    expect(calculateInvoicePreview([line, line], true)).toEqual({
        withoutVat: 2.02,
        vat: 0.42,
        withVat: 2.44,
    });
});

it('converts gross unit prices and discounts before rounding to net cents', () => {
    expect(adjustedUnitPrice('121', '21', true, '10', true)).toBe('90.00');
    expect(adjustedUnitPrice('112', '12', true, '56', false)).toBe('50.00');
    expect(adjustedUnitPrice('0.01', '0', false, '50', true)).toBe('0.01');
    expect(adjustedUnitPrice('1', '0', false, '1.01', false)).toBeNull();
});
