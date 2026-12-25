{{-- "Assign role" for a registration that has none yet: choose Admin or Delivery Man, then Confirm. --}}
<x-confirm-action :action="route('admin.users.assign-role', $user)" title="Assign a role to {{ $user->name }}" button="Assign role" confirm="Confirm" color="success" icon="bi-person-check" :outline="false">
    <span class="d-block text-start text-wrap">{{ $user->email }}{{ $user->phone ? ' · '.$user->phone : '' }}</span>
    <x-slot:fields>
        <div class="text-start text-wrap">
            <label for="assign-{{ $user->id }}" class="form-label mt-3 mb-1">Role</label>
            <select id="assign-{{ $user->id }}" name="role" class="form-select" required>
                <option value="">Choose a role…</option>
                @foreach(\App\Services\Users\UserRoleService::ROLES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </select>
            <ul class="small text-secondary mt-3 mb-0 ps-3">
                <li><strong>Admin</strong>: can log in straight away with full access to parcels, riders, users and Finance. Never given parcels.</li>
                <li><strong>Delivery Man</strong>: must still be approved before logging in or being given parcels.</li>
            </ul>
        </div>
    </x-slot:fields>
</x-confirm-action>
