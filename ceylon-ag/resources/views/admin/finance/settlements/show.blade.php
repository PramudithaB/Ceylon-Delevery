@php use App\Support\Money; $s = $settlement; @endphp
<x-admin-layout :title="'Handover '.$s->reference" subtitle="Money received from a rider">
    <x-slot:actions>
        <a href="{{ route('admin.finance.riders.show', $s->rider) }}" class="btn btn-outline-secondary btn-sm d-print-none"><i class="bi bi-arrow-left me-1"></i>{{ $s->rider->name }}</a>
        <button type="button" class="btn btn-outline-secondary btn-sm d-print-none" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>
        <a href="{{ route('admin.finance.settlements.pdf', $s) }}" class="btn btn-ceylon btn-sm d-print-none"><i class="bi bi-file-earmark-pdf me-1"></i>Download PDF</a>
    </x-slot:actions>

    <div class="card receipt mx-auto">
        <div class="card-body p-4">
            <div class="d-flex align-items-center gap-3 border-bottom border-2 border-dark pb-3 mb-3">
                <img src="{{ asset('images/brand/ceylon-ag-logo-96.webp') }}" alt="" width="52" height="52" class="rounded-circle">
                <div class="me-auto"><div class="fs-4 fw-bold lh-1">Ceylon AG</div><div class="small text-secondary text-uppercase" style="letter-spacing:.08em">COD handover receipt</div></div>
                <div class="text-end"><div class="font-monospace fw-bold">{{ $s->reference }}</div><div class="small">{{ $s->received_at->local()->format('d M Y, h:i A') }}</div></div>
            </div>
            @if($s->isVoided())
                <div class="alert alert-danger"><strong>CANCELLED</strong> on {{ $s->voided_at->local()->format('d M Y, h:i A') }} by {{ $s->voider?->name }}: {{ $s->void_reason }}</div>
            @endif
            <div class="small text-secondary text-uppercase">Received from</div>
            <div class="fs-5 fw-bold">{{ $s->rider->name }}</div>
            @if($s->rider->phone)<div class="small">{{ $s->rider->phone }}</div>@endif
            <div class="border rounded-3 p-3 my-3">
                <div class="small text-secondary text-uppercase">Amount received</div>
                <div class="display-6 fw-bold">{{ Money::format($s->amount) }}</div>
            </div>
            <dl class="row small mb-0">
                <dt class="col-5 fw-normal text-secondary">Payment method</dt><dd class="col-7 text-end fw-semibold">{{ $s->payment_method->label() }}</dd>
                <dt class="col-5 fw-normal text-secondary">Payment reference</dt><dd class="col-7 text-end fw-semibold">{{ $s->payment_reference ?: '—' }}</dd>
                <dt class="col-5 fw-normal text-secondary">Owed before</dt><dd class="col-7 text-end fw-semibold">{{ Money::format($s->balance_before) }}</dd>
                <dt class="col-5 fw-normal text-secondary">Owed after</dt><dd class="col-7 text-end fw-semibold">{{ Money::format($s->balance_after) }}</dd>
                @if($s->for_date)<dt class="col-5 fw-normal text-secondary">For deliveries of</dt><dd class="col-7 text-end">{{ $s->for_date->format('d M Y') }}</dd>@endif
                <dt class="col-5 fw-normal text-secondary">Recorded</dt><dd class="col-7 text-end">{{ $s->created_at->local()->format('d M Y, h:i A') }}</dd>
                <dt class="col-5 fw-normal text-secondary">Received by</dt><dd class="col-7 text-end fw-semibold">{{ $s->receiver->name }}</dd>
                @if($s->remarks)<dt class="col-5 fw-normal text-secondary">Remarks</dt><dd class="col-7 text-end">{{ $s->remarks }}</dd>@endif
            </dl>
            <div class="d-flex justify-content-between mt-5 pt-3 small">
                <div class="border-top border-dark pt-1 px-3">Received by (signature)</div>
                <div class="border-top border-dark pt-1 px-3">Rider (signature)</div>
            </div>
        </div>
    </div>

    @unless($s->isVoided())
        <div class="text-center mt-3 d-print-none">@include('admin.finance.partials.cancel-handover', ['s' => $s])</div>
    @endunless
</x-admin-layout>
