{{--
    Shared page furniture for the Admin and Rider layouts:
    toast notifications (session messages; scripts add more with window.ui.toast),
    the confirmation dialog used by any form or button with data-confirm, and the page loading bar.
--}}
<div class="page-loading-bar" id="page-loading" aria-hidden="true"></div>
<div class="toast-stack" id="toast-stack" aria-live="polite" aria-atomic="false">
    @foreach(['status' => 'success', 'error' => 'error'] as $key => $type)
        @if(session($key))
            <div class="ui-toast {{ $type }}" role="{{ $type === 'error' ? 'alert' : 'status' }}" data-toast>
                <span class="ui-toast-icon"><i class="bi {{ $type === 'error' ? 'bi-exclamation-triangle-fill' : 'bi-check-lg' }}"></i></span>
                <div class="min-w-0">
                    <div class="ui-toast-title">{{ $type === 'error' ? 'Something went wrong' : 'Done' }}</div>
                    <div>{{ session($key) }}</div>
                </div>
                <button type="button" class="btn-close" aria-label="Close" data-toast-close></button>
            </div>
        @endif
    @endforeach
</div>
<div class="modal fade" id="ui-confirm" tabindex="-1" aria-labelledby="ui-confirm-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm-md">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="ui-confirm-title">Are you sure?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-2 text-secondary" data-confirm-text></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-ceylon" data-confirm-ok>Confirm</button>
            </div>
        </div>
    </div>
</div>
