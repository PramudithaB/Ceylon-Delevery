{{-- The "Change role" dialog, opened from the Manage menu. --}}
<div class="modal fade text-start text-wrap" id="role-{{ $user->id }}" tabindex="-1" aria-labelledby="role-{{ $user->id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('admin.users.role', $user) }}" class="modal-content" onsubmit="this.querySelector('[type=submit]').disabled = true">
            @csrf
            @method('PATCH')
            <div class="modal-header">
                <h2 class="modal-title h5" id="role-{{ $user->id }}-title">Change {{ $user->name }}'s role</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label for="role-{{ $user->id }}-select" class="form-label">New role</label>
                <select id="role-{{ $user->id }}-select" name="role" class="form-select" required>
                    @foreach(\App\Services\Users\UserRoleService::ROLES as $value => $label)<option value="{{ $value }}" @selected($user->role !== $value) @disabled($user->role === $value)>{{ $label }}{{ $user->role === $value ? ' (current)' : '' }}</option>@endforeach
                </select>
                <p class="mt-3 mb-0">
                    @if($user->isAdmin())
                        {{ $user->name }} loses all Admin access now, is signed out, and must be approved before logging in or being given parcels.
                    @else
                        {{ $user->name }} gets full access to parcels, riders, users and Finance, is signed out, and can no longer be given parcels.
                    @endif
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-{{ $user->isAdmin() ? 'danger' : 'ceylon' }}">Confirm</button>
            </div>
        </form>
    </div>
</div>
