@php use App\Enums\PrintJobStatus; @endphp
<x-admin-layout :title="($job->type === 'reprint' ? 'Reprint labels' : 'Print labels').' · '.$job->job_code" :subtitle="$job->batch->batch_code.' · '.number_format($job->units_count).' labels · 4 × 6 inch thermal'">
    <x-slot:actions>
        <a href="{{ route('admin.bulk-history.show', $job->batch) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-clock-history me-1"></i>Batch {{ $job->batch->batch_code }}</a>
    </x-slot:actions>

    <div class="row g-3">
        <div class="col-xl-7 order-2 order-xl-1">
            <div class="card h-100">
                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                    <span class="me-auto"><i class="bi bi-printer me-2 text-success"></i>Labels <span class="small text-secondary">{{ number_format($job->units_count) }} × 4 × 6 in</span></span>
                    <a href="{{ route('admin.stock-print-jobs.pdf', $job) }}" class="btn btn-outline-ceylon btn-sm" id="download-pdf" download>
                        <i class="bi bi-file-earmark-pdf me-1"></i>Download PDF
                    </a>
                    {{-- Opens the label sheet on its own page, which opens the print dialog itself. --}}
                    <a href="{{ route('admin.stock-print-jobs.labels', [$job, 'print' => 1]) }}" target="_blank" class="btn btn-ceylon btn-sm" id="print-all">
                        <i class="bi bi-printer me-1"></i>Print Labels
                    </a>
                </div>
                @if($job->isOpen())
                    <div class="alert alert-warning rounded-0 border-0 border-bottom small mb-0 py-2">
                        <i class="bi bi-info-circle me-1"></i>Printing or downloading does not put the orders In Warehouse. After the labels are printed, click <strong>Confirm Print Completed</strong>.
                    </div>
                @endif
                <iframe id="label-sheet" src="{{ route('admin.stock-print-jobs.labels', [$job, 'embed' => 1]) }}" title="Label sheet" class="label-sheet-frame"></iframe>
            </div>
        </div>

        <div class="col-xl-5 order-1 order-xl-2">
            @if($job->isOpen())
                <div class="card mb-3">
                    <div class="card-body">
                        <ol class="print-steps mb-0">
                            <li><strong>Print Labels</strong> opens the labels in a new tab with the print dialog: choose the label printer, paper <strong>4 × 6 in</strong>, margins <strong>None</strong>, scale <strong>100%</strong>. Or <strong>Download PDF</strong> and print the file.</li>
                            <li><strong>Check the labels.</strong> Every label printed clearly and its barcode scans.</li>
                            <li><strong>Confirm.</strong> The items then move to <em>In Warehouse</em>.</li>
                        </ol>
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.stock-print-jobs.confirm', $job) }}" class="card border-success mb-3">
                    @csrf
                    <div class="card-body">
                        <div class="row g-2 align-items-end">
                            <div class="col-sm-5">
                                <label for="labels_printed" class="form-label small mb-1">Labels printed correctly</label>
                                <input type="number" id="labels_printed" name="labels_printed" min="1" value="{{ old('labels_printed', $job->units_count) }}" class="form-control @error('labels_printed') is-invalid @enderror" required>
                            </div>
                            <div class="col-sm-7">
                                <div class="form-check mb-2">
                                    <input class="form-check-input @error('checked') is-invalid @enderror" type="checkbox" name="checked" value="1" id="checked" required>
                                    <label class="form-check-label small" for="checked">All {{ number_format($job->units_count) }} labels printed and scan correctly</label>
                                </div>
                            </div>
                        </div>
                        @error('labels_printed')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        @error('checked')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    <div class="card-footer bg-white">
                        <button class="btn btn-success w-100 py-2 fw-semibold"><i class="bi bi-check2-circle me-1"></i>Confirm Print Completed</button>
                        <div class="small text-secondary text-center mt-2">Recorded with your name, {{ auth()->user()->name }}, and the date and time.</div>
                    </div>
                </form>

                <div class="card">
                    <div class="card-body d-flex flex-wrap gap-2 align-items-end">
                        <form method="POST" action="{{ route('admin.stock-print-jobs.fail', $job) }}" class="d-flex gap-2 flex-grow-1">
                            @csrf
                            <input name="reason" maxlength="255" class="form-control form-control-sm" placeholder="What went wrong? (optional)" aria-label="Reason">
                            <button class="btn btn-outline-danger btn-sm text-nowrap"><i class="bi bi-x-octagon me-1"></i>Print failed</button>
                        </form>
                        <form method="POST" action="{{ route('admin.stock-print-jobs.cancel', $job) }}" data-confirm="Cancel this print? Nothing will be marked as printed." data-confirm-danger>
                            @csrf<button class="btn btn-outline-secondary btn-sm">Cancel print</button>
                        </form>
                    </div>
                </div>
            @else
                <div @class(['alert', 'alert-success' => $job->status === PrintJobStatus::Confirmed, 'alert-secondary' => $job->status !== PrintJobStatus::Confirmed])>
                    <x-status-badge :status="$job->status" class="me-1" />
                    @if($job->labels_confirmed) {{ number_format($job->labels_confirmed) }} labels @endif
                    @if($job->notes)<div class="small mt-1">{{ $job->notes }}</div>@endif
                </div>
                @if($remaining > 0)
                    <p class="small">{{ number_format($remaining) }} labels of this upload still need printing. <a href="{{ route('admin.stock-imports.show', $job->batch) }}">Go to the upload</a>.</p>
                @endif
            @endif

            <div class="card mt-3">
                <ul class="list-group list-group-flush small">
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Status</span><x-status-badge :status="$job->status" /></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Type</span><span>{{ $job->type === 'reprint' ? 'Reprint' : 'First print' }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Labels</span><span>{{ number_format($job->units_count) }} · {{ $job->sizeLabel() }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Opened</span><span>{{ $job->opener->name }} · {{ $job->opened_at->local()->format('d M Y, H:i') }}</span></li>
                    @if($job->confirmer)
                        <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">{{ $job->status === PrintJobStatus::Confirmed ? 'Confirmed by' : 'Closed by' }}</span><span>{{ $job->confirmer->name }} · {{ $job->confirmed_at->local()->format('d M Y, H:i') }}</span></li>
                    @endif
                    @if($job->type === 'reprint' && $job->notes)<li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Reason</span><span>{{ $job->notes }}</span></li>@endif
                </ul>
            </div>
        </div>
    </div>
</x-admin-layout>
