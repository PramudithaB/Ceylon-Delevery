{{-- What an Admin can do with $user. The server checks everything again (UserPolicy, UserRoleService, UserAccountService). --}}
@php
    use App\Models\User;
    $self = $user->is(auth()->user());
    // Why the role can't be changed now, or null.
    $locked = match (true) {
        $self => 'You cannot change your own role',
        $user->isDeliveryMan() && ! $user->isApproved() => 'Approve or activate the account first',
        default => null,
    };
@endphp
@if($user->needsRole())
    @include('admin.users.partials.assign-role')
@elseif($user->isDeliveryMan() && $user->status === User::STATUS_PENDING)
    <x-confirm-action :action="route('admin.delivery-men.approve', $user)" title="Approve {{ $user->name }}?" button="Approve" color="success" icon="bi-check2" :outline="false">
        <span class="d-block text-start text-wrap">{{ $user->name }} will be able to log in, see the parcels assigned to them and record deliveries.</span>
    </x-confirm-action>
@endif
<div class="dropdown d-inline-block">
    <button type="button" class="btn btn-light border btn-sm dropdown-toggle" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="Actions for {{ $user->name }}">Manage</button>
    <ul class="dropdown-menu dropdown-menu-end small">
        <li><a class="dropdown-item" href="{{ route('admin.users.edit', $user) }}"><i class="bi bi-pencil-square me-2"></i>Edit user</a></li>
        @if($user->isDeliveryMan())
            <li><a class="dropdown-item" href="{{ route('admin.riders.show', $user) }}"><i class="bi bi-person-badge me-2"></i>Rider profile</a></li>
        @endif
        @if($locked)
            <li><span class="dropdown-item disabled" aria-disabled="true"><i class="bi bi-lock me-2"></i>{{ $locked }}</span></li>
        @elseif(! $user->needsRole())
            <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#role-{{ $user->id }}"><i class="bi bi-arrow-left-right me-2"></i>Change role</button></li>
        @endif
        @if(! $self)
            @if($user->hasValidRole() && $user->status === User::STATUS_APPROVED)
                <li>
                    @if($user->is_active)
                        <form method="POST" action="{{ route('admin.users.deactivate', $user) }}" data-confirm="{{ $user->name }} is logged out at once and can't log in until activated again. All their records stay." data-confirm-title="Deactivate {{ $user->name }}?" data-confirm-ok="Deactivate" data-confirm-danger>
                            @csrf
                            <button class="dropdown-item"><i class="bi bi-pause-circle me-2"></i>Deactivate</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.users.activate', $user) }}" data-confirm="{{ $user->name }} will be able to log in again." data-confirm-title="Activate {{ $user->name }}?" data-confirm-ok="Activate">
                            @csrf
                            <button class="dropdown-item"><i class="bi bi-play-circle me-2"></i>Activate</button>
                        </form>
                    @endif
                </li>
            @endif
            <li><hr class="dropdown-divider"></li>
            <li>
                <form method="POST" action="{{ route('admin.users.destroy', $user) }}" data-confirm="Permanently delete {{ $user->name }} ({{ $user->email }})? This cannot be undone. An account with any parcel, money or activity record is kept instead." data-confirm-title="Delete user?" data-confirm-ok="Delete user" data-confirm-danger>
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="confirm" value="{{ $user->email }}">
                    <button class="dropdown-item text-danger"><i class="bi bi-trash3 me-2"></i>Delete user</button>
                </form>
            </li>
        @endif
    </ul>
</div>
@if(! $locked && ! $user->needsRole())
    @include('admin.users.partials.change-role')
@endif
