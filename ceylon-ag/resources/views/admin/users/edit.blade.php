<x-admin-layout title="Edit {{ $user->name }}" subtitle="Contact details and login email">
    <x-slot:actions>
        <a href="{{ route('admin.users.show', $user) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Back to user</a>
    </x-slot:actions>

    <form method="POST" action="{{ route('admin.users.update', $user) }}" class="card col-xl-8 px-0">
        @csrf
        @method('PUT')
        <div class="card-header"><i class="bi bi-pencil-square me-1"></i>Details</div>
        <div class="card-body row g-3">
            @foreach([['name', 'Full name', 'text', 255, true], ['email', 'Email address (login)', 'email', 255, true], ['phone', 'Phone number', 'tel', 20, false], ['address', 'Address', 'text', 500, false]] as [$field, $label, $type, $max, $required])
                <div class="{{ in_array($field, ['email', 'phone'], true) ? 'col-md-6' : 'col-12' }}">
                    <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                    <input id="{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ old($field, $user->$field) }}" class="form-control @error($field) is-invalid @enderror" maxlength="{{ $max }}" autocomplete="off" @required($required)>
                    @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            @endforeach
        </div>
        <div class="card-footer bg-white d-flex justify-content-end gap-2">
            <a href="{{ route('admin.users.show', $user) }}" class="btn btn-light border">Cancel</a>
            <button class="btn btn-ceylon">Save changes</button>
        </div>
    </form>
</x-admin-layout>
