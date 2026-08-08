import { describe, expect, it } from 'vitest';
import { calculateCreditNotePreview } from '../../resources/js/lib/creditNoteCalculator';

describe('credit note preview', () => {
    it('mirrors positive editor values as negative line-rounded differences', () => {
        expect(
            calculateCreditNotePreview(
                [
                    {
                        corrected_invoice_item_id: 1,
                        description: 'Correction',
                        quantity: '0.333',
                        unit: 'hour',
                        unit_price_without_vat: '100.00',
                        vat_rate: '21.00',
                    },
                ],
                true,
            ),
        ).toEqual({ withoutVat: -33.3, vat: -6.99, withVat: -40.29 });
    });
});
