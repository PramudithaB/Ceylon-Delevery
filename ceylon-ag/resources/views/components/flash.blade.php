{{-- Validation problems stay on the page next to the form. Success and error messages show as toasts (x-ui-shell). --}}
@if($errors->any() && ! ($errors->count() === 1 && $errors->has('email')))
    <div class="alert alert-danger d-flex gap-2" role="alert">
        <i class="bi bi-exclamation-circle-fill mt-1 flex-shrink-0"></i>
        <div>
            <div class="fw-semibold mb-1">Please fix the following</div>
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    </div>
@endif
