@props(['value' => '', 'error' => null])
{{-- Works without JavaScript (GET /track); with it, the result appears in place. --}}
<form method="GET" action="{{ route('tracking.show') }}" id="track-form" class="track-form" novalidate role="search" aria-label="Track a parcel">
    <label for="track-id" class="form-label fw-semibold">Order ID or Waybill ID</label>
    <div class="track-input-group">
        <span class="track-input-icon" aria-hidden="true"><i class="bi bi-upc-scan"></i></span>
        <input type="text" id="track-id" name="id" value="{{ $value }}" @class(['form-control form-control-lg track-input', 'is-invalid' => $error])
               placeholder="e.g. WAY-20261217-000123" maxlength="60" autocomplete="off" autocapitalize="characters" spellcheck="false"
               aria-describedby="track-help track-feedback" required pattern="[A-Za-z0-9][A-Za-z0-9\-_\/.#]{0,49}">
        <button type="submit" class="btn btn-ceylon btn-lg track-submit" id="track-submit">
            <span class="track-submit-text"><i class="bi bi-search me-2"></i>Track Parcel</span>
            <span class="track-submit-busy d-none"><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Tracking…</span>
        </button>
    </div>
    <div id="track-feedback" @class(['track-feedback', 'is-error' => $error]) role="alert" aria-live="polite">{{ $error }}</div>
    <div id="track-help" class="form-text mt-2"><i class="bi bi-info-circle me-1"></i>You'll find it on your order confirmation or on the delivery label. No account needed.</div>
</form>
