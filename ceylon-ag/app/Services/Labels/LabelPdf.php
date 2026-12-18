<?php

namespace App\Services\Labels;

use App\Models\StockUnit;
use App\Support\Pdf\PdfWriter;
use Illuminate\Support\Str;
use Picqer\Barcode\Types\TypeCode128;

/**
 * Labels as a PDF: 4 × 6 inch pages, one label per page, the same content as the label
 * print sheet (brand, deliver-to, COD, Code 128 barcode, Item ID, Waybill ID, order details).
 *
 * The barcode is drawn with vector bars whose width is a whole number of 203 dpi printer
 * dots, so thermal printers print every bar the same width and scanners read it reliably.
 *
 * Creating a PDF changes nothing: labels count as printed only after "Confirm Print Completed".
 */
class LabelPdf
{
    private const W = 288.0; // 4 in

    private const H = 432.0; // 6 in

    private const M = 13.0;  // margin

    private const DOT = 72 / 203; // one dot of a 203 dpi thermal printer, in points

    private PdfWriter $pdf;

    private TypeCode128 $code128;

    /**
     * @param  iterable<StockUnit>  $units  in label order (with batch loaded)
     * @param  array{total: int, footer: string, reprint?: bool, title?: string}  $meta
     * @return resource the PDF, rewound
     */
    public function render(iterable $units, array $meta)
    {
        $this->pdf = new PdfWriter(self::W, self::H);
        $this->code128 = new TypeCode128;
        $this->pdf->addJpeg('Logo', $this->logo());

        $i = 0;
        foreach ($units as $unit) {
            $this->label($unit, ++$i, $meta);
        }

        return $this->pdf->finish(['Title' => $meta['title'] ?? 'Ceylon AG labels', 'Creator' => 'Ceylon AG Delivery Management']);
    }

    private function label(StockUnit $unit, int $number, array $meta): void
    {
        $p = $this->pdf;
        $p->beginPage();
        $m = self::M;
        $inner = self::W - 2 * $m;

        // Header: logo, brand, label count and date
        $p->image('Logo', $m, 11, 42, 42, circle: true);
        $p->text('Ceylon AG', $m + 50, 30, 17, 'F2');
        $p->text($unit->isOrder() ? 'DELIVERY LABEL' : 'ITEM LABEL', $m + 50, 43, 7, 'F1', spacing: 1.2);
        $p->text($number.' / '.number_format($meta['total']), self::W - $m, 28, 8, 'F2', 'right');
        $p->text($unit->received_date->format('d M Y'), self::W - $m, 39, 8, 'F1', 'right');
        if (! empty($meta['reprint'])) {
            $p->text('REPRINT', self::W - $m, 50, 7, 'F2', 'right');
        }
        $p->line($m, 59, self::W - $m, 59, 2.5);

        // Deliver to + COD (orders), or the product (item records)
        $y = 66;
        if ($unit->isOrder()) {
            $codW = 86;
            $left = $inner - $codW - 8;
            $p->text('DELIVER TO', $m, $y + 7, 6.5, 'F1', spacing: 0.8);
            $p->text($p->fit((string) $unit->customer_name, 'F2', 13.5, $left), $m, $y + 22, 13.5, 'F2');
            $ly = $y + 34;
            foreach ($p->wrap((string) $unit->customer_address, 'F1', 9, $left, 4) as $line) {
                $p->text($line, $m, $ly, 9);
                $ly += 10.5;
            }
            $p->text($p->fit(Str::upper((string) $unit->city), 'F2', 13, $left), $m, $ly + 4, 13, 'F2');
            $p->text($p->fit(collect([$unit->customer_phone, $unit->customer_phone_2])->filter()->implode(' / '), 'F2', 9.5, $left), $m, $ly + 17, 9.5, 'F2');

            $codX = self::W - $m - $codW;
            $p->strokeRect($codX, $y + 2, $codW, 72, 2.5, 5);
            $hasCod = bccomp((string) $unit->cod_amount, '0', 2) === 1;
            $p->text($hasCod ? 'COD (RS)' : 'COD', $codX + $codW / 2, $y + 26, 6.5, 'F1', 'center', 0.8);
            $amount = $hasCod ? number_format((float) $unit->cod_amount, 2) : 'NO COD';
            $size = 15;
            while ($size > 8 && $p->width($amount, 'F2', $size) > $codW - 10) {
                $size -= 0.5;
            }
            $p->text($amount, $codX + $codW / 2, $y + 47, $size, 'F2', 'center');
            $y = 172;
        } else {
            $p->text($p->fit((string) $unit->product?->name, 'F2', 24, $inner), $m, $y + 26, 24, 'F2');
            $meta2 = collect([$unit->product?->size, $unit->variant])->filter()->implode(' · ');
            if ($meta2 !== '') {
                $p->text($p->fit($meta2, 'F1', 11, $inner), $m, $y + 42, 11);
            }
            $y = 124;
        }

        // Barcode
        $boxH = 98;
        $p->strokeRect($m, $y, $inner, $boxH, 1.6, 5);
        $this->barcode((string) $unit->barcode, $m + 10, $y + 8, $inner - 20, 66);
        $p->text((string) $unit->barcode, self::W / 2, $y + $boxH - 9, 14, 'F3', 'center', 1.5);
        $y += $boxH + 7;

        // Item ID and Waybill ID
        $half = ($inner - 6) / 2;
        foreach ([[$m, 'ITEM ID', $unit->unit_code], [$m + $half + 6, 'WAYBILL ID', $unit->waybill_code]] as [$x, $label, $value]) {
            $p->strokeRect($x, $y, $half, 34, 1.6, 5);
            $p->text($label, $x + 6, $y + 10, 6.5, 'F1', spacing: 0.8);
            $size = 11.5;
            while ($size > 7 && $p->width((string) $value, 'F3', $size) > $half - 12) {
                $size -= 0.5;
            }
            $p->text((string) $value, $x + 6, $y + 26, $size, 'F3');
        }
        $y += 42;

        // Details
        $rows = [];
        if ($unit->isOrder()) {
            $rows[] = ['Order number', (string) $unit->order_number];
            if ($unit->order_description) {
                $rows[] = ['Contents', $unit->order_description];
            }
            if ($unit->remarks) {
                $rows[] = ['Remarks', $unit->remarks];
            }
        }
        $rows[] = ['Upload batch', (string) $unit->batch?->batch_code];
        if ($unit->batch_number) {
            $rows[] = ['Batch / lot no.', $unit->batch_number];
        }
        $rows[] = ['Registered', $unit->received_date->format('d M Y')];

        foreach (array_slice($rows, 0, 6) as [$label, $value]) {
            if ($y + 15 > self::H - 30) {
                break;
            }
            $p->text($label, $m, $y + 10, 8.5);
            $p->text($p->fit($value, 'F2', 8.5, $inner * 0.62), self::W - $m, $y + 10, 8.5, 'F2', 'right');
            $p->line($m, $y + 15, self::W - $m, $y + 15, 0.6);
            $y += 17;
        }

        // Footer
        $p->line($m, self::H - 22, self::W - $m, self::H - 22, 0.6);
        $p->text($meta['footer'].(! empty($meta['reprint']) ? ' · REPRINT' : ''), $m, self::H - 11, 7);
        $p->text($p->fit($unit->isOrder() ? 'Order '.$unit->order_number : (string) $unit->product?->sku, 'F1', 7, $inner / 2), self::W - $m, self::H - 11, 7, 'F1', 'right');

        $p->endPage();
    }

    /** Code 128 bars, centred in the box, each module a whole number of printer dots. */
    private function barcode(string $code, float $x, float $y, float $maxWidth, float $height): void
    {
        $barcode = $this->code128->getBarcode($code);
        $modules = max(1, $barcode->getWidth());
        $dots = max(2, (int) floor($maxWidth / $modules / self::DOT));
        $module = $dots * self::DOT;
        if ($module * $modules > $maxWidth) {
            $module = $maxWidth / $modules; // very long codes: fill the width instead
        }

        $cursor = $x + ($maxWidth - $module * $modules) / 2;
        foreach ($barcode->getBars() as $bar) {
            $w = $bar->getWidth() * $module;
            if ($bar->isBar()) {
                $this->pdf->fillRect($cursor, $y, $w, $height);
            }
            $cursor += $w;
        }
    }

    /** The brand logo, made small (240 px) for the PDF once and kept in storage. */
    private function logo(): string
    {
        $path = public_path('images/brand/ceylon-ag-logo.jpg');
        $cached = storage_path('app/label-pdf-logo-'.filemtime($path).'.jpg');
        if (is_file($cached)) {
            return (string) file_get_contents($cached);
        }

        $source = function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : false;
        if (! $source) {
            return (string) file_get_contents($path);
        }
        $small = imagecreatetruecolor(240, 240);
        imagecopyresampled($small, $source, 0, 0, 0, 0, 240, 240, imagesx($source), imagesy($source));
        ob_start();
        imagejpeg($small, null, 88);
        $jpeg = (string) ob_get_clean();
        @file_put_contents($cached, $jpeg);

        return $jpeg;
    }
}
