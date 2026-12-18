<x-admin-layout title="Find item" subtitle="Scan or type a barcode, Item ID, Waybill ID or parcel number">
    <div class="row justify-content-center">
        <div class="col-lg-7">
            <form method="GET" action="{{ route('admin.stock-units.lookup') }}" class="card">
                <div class="card-body">
                    <label for="code" class="form-label fw-semibold">Code</label>
                    <div class="input-group input-group-lg">
                        <span class="input-group-text bg-white"><i class="bi bi-upc-scan"></i></span>
                        <input id="code" name="code" value="{{ $code }}" class="form-control font-monospace" placeholder="ITM00000018" autocomplete="off" autofocus required>
                        <button class="btn btn-ceylon">Find</button>
                    </div>
                    <div class="form-text">A USB or Bluetooth scanner types the code and presses Enter for you.</div>
                    @if($message)
                        <div class="alert alert-warning mt-3 mb-0"><i class="bi bi-exclamation-triangle me-1"></i>{{ $message }}</div>
                    @endif
                </div>
            </form>
        </div>
    </div>
</x-admin-layout>
