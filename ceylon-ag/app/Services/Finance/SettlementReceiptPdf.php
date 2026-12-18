<?php

namespace App\Services\Finance;

use App\Models\RiderSettlement;
use App\Support\Money;
use App\Support\Pdf\PdfWriter;

/** An A5 receipt for money a rider handed over. */
class SettlementReceiptPdf
{
    private const W = 420.0; // A5 portrait, points

    private const H = 595.0;

    /** @return resource the PDF, rewound */
    public function render(RiderSettlement $s)
    {
        $p = new PdfWriter(self::W, self::H);
        $logo = public_path('images/brand/ceylon-ag-logo-192.jpg');
        if (is_file($logo)) {
            $p->addJpeg('Logo', (string) file_get_contents($logo));
        }
        $p->beginPage();
        $m = 36;

        if (is_file($logo)) {
            $p->image('Logo', $m, 32, 44, 44, circle: true);
        }
        $p->text('Ceylon AG', $m + 54, 52, 18, 'F2');
        $p->text('COD HANDOVER RECEIPT', $m + 54, 67, 7.5, 'F1', spacing: 1.1);
        $p->text($s->reference, self::W - $m, 50, 10, 'F3', 'right');
        $p->text($s->received_at->local()->format('d M Y, h:i A'), self::W - $m, 65, 8, 'F1', 'right');
        $p->line($m, 86, self::W - $m, 86, 2);

        if ($s->isVoided()) {
            $p->text('CANCELLED', self::W / 2, 120, 26, 'F2', 'center', 3);
            $p->text($p->fit('Reason: '.$s->void_reason, 'F1', 9, self::W - 2 * $m), self::W / 2, 136, 9, 'F1', 'center');
        }

        $y = $s->isVoided() ? 172 : 124;
        $p->text('RECEIVED FROM', $m, $y, 7, 'F1', spacing: .8);
        $p->text($p->fit($s->rider->name, 'F2', 14, self::W - 2 * $m), $m, $y + 18, 14, 'F2');
        if ($s->rider->phone) {
            $p->text($s->rider->phone, $m, $y + 32, 9);
        }

        $y += 62;
        $p->strokeRect($m, $y, self::W - 2 * $m, 64, 1.2, 8);
        $p->text('AMOUNT RECEIVED', $m + 14, $y + 22, 7, 'F1', spacing: .8);
        $p->text(Money::format($s->amount), $m + 14, $y + 48, 24, 'F2');

        $y += 96;
        $rows = [
            ['Payment method', $s->payment_method->label()],
            ['Payment reference', $s->payment_reference ?: '-'],
            ['Owed before', Money::format($s->balance_before)],
            ['Owed after', Money::format($s->balance_after)],
            ['Received by', $s->receiver->name],
        ];
        foreach ($rows as [$label, $value]) {
            $p->text($label, $m, $y, 9.5);
            $p->text($p->fit((string) $value, 'F2', 9.5, 200), self::W - $m, $y, 9.5, 'F2', 'right');
            $p->line($m, $y + 7, self::W - $m, $y + 7, .4);
            $y += 22;
        }
        if ($s->remarks) {
            $y += 6;
            $p->text('Remarks', $m, $y, 8, 'F2');
            foreach ($p->wrap($s->remarks, 'F1', 9, self::W - 2 * $m, 4) as $line) {
                $y += 12;
                $p->text($line, $m, $y, 9);
            }
        }

        $p->line($m, self::H - 92, $m + 140, self::H - 92, .6);
        $p->text('Received by (signature)', $m, self::H - 80, 8);
        $p->line(self::W - $m - 140, self::H - 92, self::W - $m, self::H - 92, .6);
        $p->text('Rider (signature)', self::W - $m, self::H - 80, 8, 'F1', 'right');
        $p->text('Printed '.now()->local()->format('d M Y, h:i A').' · Ceylon AG Delivery Management', self::W / 2, self::H - 36, 7, 'F1', 'center');
        $p->endPage();

        return $p->finish(['Title' => "Receipt {$s->reference}", 'Creator' => 'Ceylon AG Delivery Management']);
    }
}
