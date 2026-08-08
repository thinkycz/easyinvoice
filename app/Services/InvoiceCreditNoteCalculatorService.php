<?php

declare(strict_types=1);

namespace App\Services;

class InvoiceCreditNoteCalculatorService
{
    /**
     * Calculate authoritative negative corrective-document differences from positive user input.
     *
     * @param list<array{corrected_invoice_item_id:int,description:string,quantity:string,unit:string,unit_price_without_vat:string,vat_rate:string}> $items
     *
     * @return array{items:list<array{corrected_invoice_item_id:int,description:string,quantity:string,unit:string,unit_price_without_vat:string,vat_rate_snapshot:string,total_without_vat:string,total_vat:string,total_with_vat:string,order_index:int}>,totals:array{without_vat:string,vat:string,with_vat:string}}
     */
    public function calculate(array $items, bool $isVatPayer): array
    {
        $standardItems = \array_map(static fn(array $item): array => [
            'description' => $item['description'],
            'quantity' => $item['quantity'],
            'unit' => $item['unit'],
            'unit_price_without_vat' => $item['unit_price_without_vat'],
            'vat_rate' => $item['vat_rate'],
        ], $items);
        $calculation = (new InvoiceCalculatorService())->calculate($standardItems, $isVatPayer);
        $correctiveItems = [];

        foreach ($calculation['items'] as $index => $item) {
            $correctiveItems[] = [
                ...$item,
                'corrected_invoice_item_id' => $items[$index]['corrected_invoice_item_id'],
                'unit_price_without_vat' => $this->negative($item['unit_price_without_vat']),
                'total_without_vat' => $this->negative($item['total_without_vat']),
                'total_vat' => $this->negative($item['total_vat']),
                'total_with_vat' => $this->negative($item['total_with_vat']),
            ];
        }

        return [
            'items' => $correctiveItems,
            'totals' => [
                'without_vat' => $this->negative($calculation['totals']['without_vat']),
                'vat' => $this->negative($calculation['totals']['vat']),
                'with_vat' => $this->negative($calculation['totals']['with_vat']),
            ],
        ];
    }

    /**
     * Prefix a non-zero fixed-point amount with its corrective sign.
     */
    protected function negative(string $amount): string
    {
        return $amount === '0.00' ? $amount : '-' . $amount;
    }
}
