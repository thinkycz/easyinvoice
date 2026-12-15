<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Models\Invoice;
use GdImage;
use Thinkycz\LaravelCore\Support\Typer;

class PaymentQrService
{
    /**
     * A Czech payment request always uses the bank snapshot and one explicit positive amount.
     */
    public function image(Invoice $invoice, string $amount): string|null
    {
        if ($invoice->getCurrency() !== 'CZK' || !\in_array($invoice->getDocumentType(), [InvoiceDocumentTypeEnum::INVOICE, InvoiceDocumentTypeEnum::PROFORMA], true)) {
            return null;
        }
        $bank = $invoice->getBankSnapshot();
        $account = $bank['account'] ?? null;
        $code = $bank['bank_code'] ?? null;
        $symbol = $invoice->getVariableSymbol();
        if (!\is_string($account) || !\is_string($code) || $symbol === null || \preg_match('/^\\d{1,10}$/D', $symbol) !== 1 ||
            \preg_match('/^\\d{1,9}\\.\\d{2}$/D', $amount) !== 1 || (float) $amount <= 0) { return null; }
        $iban = $this->iban($account, $code);
        if ($iban === null) { return null; }

        return $this->encode('SPD*1.0*ACC:' . $iban . '*AM:' . $amount . '*CC:CZK*X-VS:' . $symbol);
    }

    /**
     * Verify both national account parts before calculating the international checksum.
     */
    public function iban(string $account, string $code): string|null
    {
        if (\preg_match('/^(?:(\\d{1,6})-)?(\\d{2,10})$/D', $account, $parts) !== 1 || \preg_match('/^\\d{4}$/D', $code) !== 1 || $code === '0000' || (int) $parts[2] === 0) { return null; }
        foreach ([$parts[1], $parts[2]] as $part) {
            $sum = 0;
            foreach (\mb_str_split($part) as $digit) { $sum = ($sum * 2 + (int) $digit) % 11; }
            if ($sum !== 0) { return null; }
        }
        $local = $code . \mb_str_pad($parts[1], 6, '0', \STR_PAD_LEFT) . \mb_str_pad($parts[2], 10, '0', \STR_PAD_LEFT);
        $remainder = 0;
        foreach (\mb_str_split($local . '123500') as $digit) { $remainder = ($remainder * 10 + (int) $digit) % 97; }

        return 'CZ' . \sprintf('%02d', 98 - $remainder) . $local;
    }

    /**
     * Multiply two Reed-Solomon symbols over GF(256).
     */
    private function multiply(int $a, int $b): int
    {
        $product = 0;
        while ($b > 0) {
            if (($b & 1) === 1) { $product ^= $a; }
            $b >>= 1;
            $a = ($a << 1) ^ (($a & 128) === 0 ? 0 : 0x11D);
        }

        return $product;
    }

    /**
     * Version 5-L has a single block of 108 data bytes and 26 parity bytes.
     */
    private function codewords(string $text): string
    {
        $bits = '0100' . \sprintf('%08b', \mb_strlen($text, '8bit'));
        foreach (\mb_str_split($text) as $char) { $bits .= \sprintf('%08b', \ord($char)); }
        $data = [];
        foreach (\mb_str_split($bits . '0000', 8) as $byte) { $data[] = (int) \bindec($byte); }
        $pad = 236;
        while (\count($data) < 108) { $data[] = $pad;
            $pad ^= 253; }
        $generator = [1];
        $root = 1;
        for ($i = 0; $i < 26; ++$i) {
            $next = [...$generator, 0];
            foreach ($generator as $j => $coefficient) { $next[$j + 1] ^= $this->multiply($coefficient, $root); }
            $root = $this->multiply($root, 2);
            $generator = $next;
        }
        $block = [...$data, ...\array_fill(0, 26, 0)];
        for ($i = 0; $i < 108; ++$i) {
            $factor = $block[$i];
            foreach ($generator as $j => $coefficient) { $block[$i + $j] ^= $this->multiply($factor, $coefficient); }
        }
        $result = '';
        foreach ([...$data, ...\array_slice($block, 108)] as $byte) { $result .= \sprintf('%08b', $byte); }

        return $result . '0000000';
    }

    /**
     * Fixed size and mask zero for bounded ASCII payment descriptors.
     */
    private function encode(string $text): string
    {
        $grid = \array_fill(0, 37, \array_fill(0, 37, null));
        for ($i = 0; $i < 37; ++$i) { $grid[6][$i] = $grid[$i][6] = $i % 2 === 0; }
        foreach ([[3, 3], [33, 3], [3, 33], [30, 30]] as [$x,$y]) {
            $alignment = $x === 30;
            $radius = $alignment ? 2 : 4;
            for ($dx = -$radius; $dx <= $radius; ++$dx) {
                for ($dy = -$radius; $dy <= $radius; ++$dy) {
                    if ($x + $dx < 0 || $x + $dx >= 37 || $y + $dy < 0 || $y + $dy >= 37) { continue; }
                    $distance = \max(\abs($dx), \abs($dy));
                    $grid[$y + $dy][$x + $dx] = $alignment ? $distance !== 1 : $distance !== 2 && $distance !== 4;
                }
            }
        }
        for ($i = 0; $i < 15; ++$i) {
            $value = ((0x77C4 >> $i) & 1) === 1;
            if ($i < 8) { $grid[$i < 6 ? $i : $i + 1][8] = $grid[8][36 - $i] = $value; } else { $grid[8][$i === 8 ? 7 : 14 - $i] = $grid[22 + $i][8] = $value; }
        }
        $grid[29][8] = true;
        $bits = $this->codewords($text);
        $index = 0;
        $up = true;
        for ($right = 36; $right > 0; $right -= 2) {
            if ($right === 6) { --$right; }
            for ($row = 0; $row < 37; ++$row) {
                $y = $up ? 36 - $row : $row;
                foreach ([$right, $right - 1] as $x) {
                    if ($grid[$y][$x] === null) { $grid[$y][$x] = ($bits[$index++] === '1') !== (($x + $y) % 2 === 0); }
                }
            }
            $up = !$up;
        }
        $image = Typer::assertInstance(\imagecreatetruecolor(360, 360), GdImage::class);
        \imagefill($image, 0, 0, 0xFFFFFF);
        foreach ($grid as $y => $line) {
            foreach ($line as $x => $black) {
                if ($black === true) { \imagefilledrectangle($image, 32 + 8 * $x, 32 + 8 * $y, 39 + 8 * $x, 39 + 8 * $y, 0); }
            }
        }
        \ob_start();
        try { \imagepng($image);

            return 'data:image/png;base64,' . \base64_encode(Typer::assertString(\ob_get_contents())); } finally { \ob_end_clean(); }
    }
}
