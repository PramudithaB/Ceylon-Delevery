{{--
    Shared bulk toolbar: Select all / Deselect all, the number selected, and a button that opens
    a confirmation dialog. Rows carry <input data-bulk-item value=… data-label=…> inside
    <table data-bulk-table="{form id}">; resources/js/bulk-select.js copies the ticked ids
    into the form as {name}[] when it is sent.
    $form, $modal, $noun ("record"), $verb ("Delete selected"), $name (field name, default derived)
--}}
<div class="d-flex flex-wrap align-items-center gap-2 px-3 py-2 border-bottom bg-light-subtle small bulk-bar" data-bulk-bar="{{ $form }}" data-noun="{{ $noun ?? 'record' }}" data-name="{{ $name ?? '' }}">
    <button type="button" class="btn btn-light border btn-sm" data-bulk-all><i class="bi bi-check2-all me-1"></i>Select all</button>
    <button type="button" class="btn btn-light border btn-sm" data-bulk-none disabled><i class="bi bi-x me-1"></i>Deselect all</button>
    <span class="fw-semibold ms-1" data-bulk-count aria-live="polite">None selected</span>
    <button type="button" class="btn btn-outline-danger btn-sm ms-auto" data-bulk-open data-bs-toggle="modal" data-bs-target="#{{ $modal }}" disabled><i class="bi bi-trash3 me-1"></i>{{ $verb ?? 'Delete selected' }}</button>
</div>
