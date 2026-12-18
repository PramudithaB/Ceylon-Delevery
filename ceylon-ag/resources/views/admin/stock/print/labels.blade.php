{{-- 4 × 6 inch thermal labels, one per page. Black on white only: thermal printers have no grey. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $code }} · {{ $units->count() }} labels</title>
    <style>
        @page { size: {{ $width }} {{ $height }}; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; font-family: Arial, Helvetica, sans-serif; color: #000; background: #fff; }
        .mono { font-family: "Courier New", Courier, monospace; font-weight: 700; }

        .label {
            width: {{ $width }}; height: {{ $height }}; overflow: hidden; padding: .16in .18in;
            display: flex; flex-direction: column; page-break-after: always; break-after: page;
        }
        .label:last-of-type { page-break-after: auto; break-after: auto; }

        header { display: flex; align-items: center; gap: .12in; padding-bottom: .1in; border-bottom: 3px solid #000; }
        header img { width: .62in; height: .62in; border-radius: 50%; object-fit: cover; }
        header .brand { font-size: 17pt; font-weight: 700; line-height: 1; }
        header .tag { font-size: 8pt; letter-spacing: 1.5px; text-transform: uppercase; margin-top: 3px; }
        header .count { margin-left: auto; text-align: right; font-size: 8pt; line-height: 1.3; }

        .product { padding: .12in 0 .08in; }
        .product .name { font-size: 26pt; font-weight: 700; line-height: 1.05; }
        .product .meta { font-size: 11pt; margin-top: 2px; }
        .ship { display: grid; grid-template-columns: 1fr 1.25in; gap: .08in; }
        .ship .to small, .cod small { display: block; font-size: 7pt; letter-spacing: 1px; text-transform: uppercase; }
        .ship .to .name { font-size: 15pt; font-weight: 700; line-height: 1.1; }
        .ship .to .addr { font-size: 9.5pt; line-height: 1.2; margin-top: 1px; max-height: .62in; overflow: hidden; }
        .ship .to .city { font-size: 14pt; font-weight: 800; text-transform: uppercase; margin-top: 2px; }
        .ship .to .tel { font-size: 10pt; font-weight: 600; }
        .cod { border: 3px solid #000; border-radius: 6px; text-align: center; padding: .05in; display: flex; flex-direction: column; justify-content: center; }
        .cod strong { font-size: 15pt; line-height: 1.1; }
        .cod.paid strong { font-size: 13pt; }

        .barcode { border: 2px solid #000; border-radius: 6px; padding: .1in .14in .06in; text-align: center; }
        .barcode .bars { height: 1.05in; }
        .barcode-svg { height: 100%; }
        .barcode-svg svg { width: 100%; height: 100%; display: block; }
        .barcode .value { font-size: 15pt; letter-spacing: 2px; margin-top: .04in; }

        .ids { display: grid; grid-template-columns: 1fr 1fr; gap: .08in; margin-top: .1in; }
        .ids div { border: 2px solid #000; border-radius: 6px; padding: .05in .08in; }
        .ids small { display: block; font-size: 7.5pt; letter-spacing: 1px; text-transform: uppercase; }
        .ids .mono { font-size: 12.5pt; line-height: 1.25; word-break: break-all; }

        table { width: 100%; border-collapse: collapse; margin-top: .08in; font-size: 9.5pt; }
        td { padding: .035in 0; border-bottom: 1px solid #000; vertical-align: top; }
        td:first-child { width: 40%; }
        td:last-child { text-align: right; font-weight: 700; word-break: break-word; }

        footer { margin-top: auto; padding-top: .06in; display: flex; justify-content: space-between; font-size: 7.5pt; border-top: 1px solid #000; }

        @media screen {
            body { background: #e9ecef; padding: 16px; }
            .label { background: #fff; margin: 0 auto 14px; box-shadow: 0 1px 6px rgba(0,0,0,.25); }
            .toolbar { position: sticky; top: 0; z-index: 1; max-width: 4in; margin: 0 auto 14px; background: #fff; border-radius: 8px; padding: 10px 14px;
                box-shadow: 0 1px 6px rgba(0,0,0,.15); font-size: 13px; display: flex; gap: 10px; align-items: center; justify-content: space-between; }
            .toolbar button { background: #14532d; color: #fff; border: 0; border-radius: 6px; padding: 8px 14px; font-size: 13px; cursor: pointer; }
            body.embedded { padding: 10px; }
            body.embedded .toolbar { display: none; }
        }
        @media print {
            .toolbar { display: none; }
            html, body { width: {{ $width }}; }
            .label { margin: 0; box-shadow: none; }
            * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body @class(['embedded' => request()->boolean('embed')])>
<div class="toolbar">
    <span><strong>{{ $code }}</strong> · {{ number_format($units->count()) }} labels · 4 × 6 in{{ $reprint ? ' · REPRINT' : '' }}
        <br><small id="print-hint">Printer: your label printer · Paper 4 × 6 in · Margins None · Scale 100%</small></span>
    <button type="button" id="print-now">Print Labels</button>
</div>

@foreach($units as $i => $unit)
    <section class="label">
        <header>
            <img src="{{ asset('images/brand/ceylon-ag-logo.jpg') }}" alt="">
            <div>
                <div class="brand">Ceylon AG</div>
                <div class="tag">{{ $unit->isOrder() ? 'Delivery label' : 'Item label' }}</div>
            </div>
            <div class="count">
                {{ $i + 1 }} / {{ $units->count() }}<br>
                {{ $unit->received_date->local()->format('d M Y') }}
            </div>
        </header>

        @if($unit->isOrder())
            <div class="ship">
                <div class="to">
                    <small>Deliver to</small>
                    <div class="name">{{ $unit->customer_name }}</div>
                    <div class="addr">{{ $unit->customer_address }}</div>
                    <div class="city">{{ $unit->city }}</div>
                    <div class="tel">{{ collect([$unit->customer_phone, $unit->customer_phone_2])->filter()->implode(' / ') }}</div>
                </div>
                <div @class(['cod', 'paid' => bccomp((string) $unit->cod_amount, '0', 2) === 0])>
                    @if(bccomp((string) $unit->cod_amount, '0', 2) === 1)
                        <small>COD (Rs)</small><strong>{{ number_format((float) $unit->cod_amount, 2) }}</strong>
                    @else
                        <small>COD</small><strong>NO COD</strong>
                    @endif
                </div>
            </div>
        @else
            <div class="product">
                <div class="name">{{ $unit->product->name }}</div>
                @if($unit->product->size || $unit->variant)
                    <div class="meta">{{ collect([$unit->product->size, $unit->variant])->filter()->implode(' · ') }}</div>
                @endif
            </div>
        @endif

        <div class="barcode">
            <div class="bars"><x-barcode :code="$unit->barcode" :height="90" /></div>
            <div class="value mono">{{ $unit->barcode }}</div>
        </div>

        <div class="ids">
            <div><small>Item ID</small><span class="mono">{{ $unit->unit_code }}</span></div>
            <div><small>Waybill ID</small><span class="mono">{{ $unit->waybill_code }}</span></div>
        </div>

        <table>
            @if($unit->isOrder())
                <tr><td>Order number</td><td class="mono"><strong>{{ $unit->order_number }}</strong></td></tr>
                @if($unit->order_description)<tr><td>Contents</td><td>{{ \Illuminate\Support\Str::limit($unit->order_description, 60) }}</td></tr>@endif
                @if($unit->remarks)<tr><td>Remarks</td><td>{{ \Illuminate\Support\Str::limit($unit->remarks, 60) }}</td></tr>@endif
            @endif
            <tr><td>Upload batch</td><td class="mono">{{ $unit->batch->batch_code }}</td></tr>
            @if($unit->batch_number)<tr><td>Batch / lot no.</td><td>{{ $unit->batch_number }}</td></tr>@endif
            @if($unit->reference_number && ! $unit->isOrder())<tr><td>Reference</td><td>{{ $unit->reference_number }}</td></tr>@endif
            @if($unit->external_reference && ! $unit->isOrder())<tr><td>External ref.</td><td>{{ $unit->external_reference }}</td></tr>@endif
            <tr><td>Registered</td><td>{{ $unit->received_date->local()->format('d M Y') }}</td></tr>
        </table>

        <footer>
            <span>{{ $code }}{{ $reprint ? ' · REPRINT' : '' }}</span>
            <span>{{ $unit->isOrder() ? 'Order '.$unit->order_number : $unit->product->sku }}</span>
        </footer>
    </section>
@endforeach

<script>
    // Opening or printing this page changes nothing: only "Confirm Print Completed" does.
    (() => {
        const button = document.getElementById('print-now');
        // Print only once the logo, barcodes and fonts are ready, so no label prints blank.
        const ready = () => Promise.all([
            document.fonts ? document.fonts.ready : Promise.resolve(),
            ...[...document.images].filter((img) => !img.complete).map((img) => new Promise((done) => { img.onload = img.onerror = done; })),
        ]);
        const print = () => ready().then(() => window.print());
        button?.addEventListener('click', print);
        @if($autoprint)
        window.addEventListener('load', () => setTimeout(() => {
            print();
            const hint = document.getElementById('print-hint');
            if (hint) hint.textContent = 'If the print dialog did not open, click Print Labels.';
        }, 250));
        @endif
    })();
</script>
</body>
</html>
