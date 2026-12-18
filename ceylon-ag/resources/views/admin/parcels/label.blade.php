@php use App\Support\Money; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Label{{ $parcels->count() > 1 ? 's ('.$parcels->count().')' : ' '.$parcels->first()->tracking_number }} · Ceylon AG</title>
    <style>
        /* 4 × 6 inch thermal label. Black only: thermal printers have no grey. */
        @page { size: 4in 6in; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { font-family: Arial, Helvetica, sans-serif; color: #000; background: #e9ecef; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .toolbar { position: sticky; top: 0; display: flex; gap: .75rem; align-items: center; justify-content: center; padding: .75rem; background: #14532d; color: #fff; font-size: 14px; z-index: 10; }
        .toolbar button { font: inherit; font-weight: 700; padding: .5rem 1.25rem; border: 0; border-radius: 6px; background: #fff; color: #14532d; cursor: pointer; }
        .toolbar a { color: #fff; }
        .sheet-wrap { padding: 1.5rem 0; display: flex; flex-direction: column; align-items: center; gap: 1.5rem; }
        .label {
            width: 4in; height: 6in; background: #fff; padding: .14in; overflow: hidden;
            display: flex; flex-direction: column; box-shadow: 0 4px 18px rgba(0,0,0,.18);
            page-break-after: always; break-after: page;
        }
        .label:last-child { page-break-after: auto; break-after: auto; }
        .head { display: flex; align-items: center; gap: .08in; border-bottom: 2px solid #000; padding-bottom: .06in; }
        .head img { width: .42in; height: .42in; border-radius: 50%; filter: grayscale(1) contrast(1.4); }
        .head .brand { font-weight: 800; font-size: 15pt; line-height: 1; }
        .head .sub { font-size: 7pt; letter-spacing: .04em; text-transform: uppercase; }
        .head .date { margin-left: auto; text-align: right; font-size: 7.5pt; }
        /* Side margins keep the Code 128 quiet zone (≥10 bar widths) clear of the label edge. */
        .barcode { padding: .1in .2in .03in; }
        .barcode .bars { height: 1in; }
        .barcode svg { width: 100%; height: 100%; display: block; }
        .tracking { text-align: center; font-family: "Courier New", monospace; font-weight: 700; font-size: 17pt; letter-spacing: .06em; }
        .box { border: 2px solid #000; border-radius: 4px; padding: .06in .08in; margin-top: .07in; }
        .caption { font-size: 6.5pt; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; }
        .to-name { font-size: 15pt; font-weight: 800; line-height: 1.15; margin-top: .02in; }
        .to-phone { font-size: 12pt; font-weight: 700; margin-top: .02in; }
        .to-address { font-size: 10pt; line-height: 1.25; margin-top: .03in; }
        .to-area { font-size: 11pt; font-weight: 800; margin-top: .03in; text-transform: uppercase; }
        .cod { display: flex; align-items: center; justify-content: space-between; background: #000; color: #fff; border-color: #000; }
        .cod .amount { font-size: 19pt; font-weight: 800; }
        .cod.paid { background: #fff; color: #000; }
        .items { font-size: 9pt; line-height: 1.3; }
        .items div { display: flex; justify-content: space-between; }
        .note { font-size: 8.5pt; font-weight: 700; }
        .foot { margin-top: auto; display: flex; justify-content: space-between; font-size: 7pt; border-top: 1px solid #000; padding-top: .04in; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet-wrap { padding: 0; gap: 0; display: block; }
            .label { box-shadow: none; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <span>{{ $parcels->count() }} {{ Str::plural('label', $parcels->count()) }} · 4 × 6 in</span>
    <button type="button" onclick="window.print()" autofocus>Print</button>
    <a href="{{ $parcels->count() === 1 ? route('admin.parcels.show', $parcels->first()) : route('admin.parcels.index') }}">Back</a>
</div>
<div class="sheet-wrap">
@foreach($parcels as $parcel)
    <section class="label" aria-label="Label {{ $parcel->tracking_number }}">
        <div class="head">
            <img src="{{ asset('images/brand/ceylon-ag-logo.jpg') }}" alt="">
            <div>
                <div class="brand">Ceylon AG</div>
                <div class="sub">Courier &amp; Delivery</div>
            </div>
            <div class="date">{{ $parcel->created_at->local()->format('d M Y') }}<br>{{ $parcel->items->sum('quantity') }} {{ Str::plural('item', $parcel->items->sum('quantity')) }}</div>
        </div>

        <div class="barcode">
            <div class="bars">{!! app(\App\Services\BarcodeService::class)->svg($parcel->barcode, 2, 80) !!}</div>
        </div>
        <div class="tracking">{{ $parcel->tracking_number }}</div>

        <div class="box">
            <div class="caption">Deliver to</div>
            <div class="to-name">{{ $parcel->recipient_name }}</div>
            <div class="to-phone">{{ $parcel->recipient_phone }}@if($parcel->recipient_alt_phone) / {{ $parcel->recipient_alt_phone }}@endif</div>
            <div class="to-address">{{ Str::limit($parcel->delivery_address, 160) }}</div>
            @if($parcel->city || $parcel->district)
                <div class="to-area">{{ collect([$parcel->city, $parcel->district])->filter()->unique()->implode(' · ') }} {{ $parcel->postal_code }}</div>
            @endif
        </div>

        @if((float) $parcel->cod_amount > 0)
            <div class="box cod">
                <div><div class="caption">Collect (COD)</div></div>
                <div class="amount">{{ Money::format($parcel->cod_amount) }}</div>
            </div>
        @else
            <div class="box cod paid">
                <div class="caption">No cash to collect</div>
                <div class="amount" style="font-size:13pt">{{ $parcel->payment_method->label() }}</div>
            </div>
        @endif

        <div class="box items">
            <div class="caption">Contents</div>
            @foreach($parcel->items->take(4) as $item)
                <div><span>{{ $item->product_name }}</span><strong>× {{ $item->quantity }}</strong></div>
            @endforeach
            @if($parcel->items->count() > 4)<div><em>+ {{ $parcel->items->count() - 4 }} more</em></div>@endif
        </div>

        @if($parcel->special_instructions)
            <div class="box note">{{ Str::limit($parcel->special_instructions, 110) }}</div>
        @endif

        <div class="foot">
            <span>From: Ceylon AG</span>
            <span>Ref #{{ $parcel->id }}</span>
        </div>
    </section>
@endforeach
</div>
</body>
</html>
