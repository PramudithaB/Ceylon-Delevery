<x-admin-layout :title="$user->name" subtitle="User account">
    <x-slot:actions>
        <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Users</a>
        @include('admin.users.partials.actions')
    </x-slot:actions>

    <div class="card mb-3">
        <div class="card-header"><i class="bi bi-person me-1"></i>Details</div>
        <ul class="list-group list-group-flush">
            @foreach([
                'User ID' => $user->id,
                'Email' => $user->email,
                'Phone' => $user->phone ?: '—',
                'Address' => $user->address ?: '—',
                'Registered' => $user->created_at?->local()->format('d M Y, h:i A') ?? '—',
                'Approved' => $user->approved_at ? $user->approved_at->local()->format('d M Y, h:i A').($user->approver ? ' by '.$user->approver->name : '') : '—',
                'Last login' => $lastLogin?->local()->format('d M Y, h:i A') ?? 'Never',
            ] as $label => $value)
                <li class="list-group-item d-flex justify-content-between gap-3"><span class="text-secondary">{{ $label }}</span><span class="text-end text-break">{{ $value }}</span></li>
            @endforeach
            <li class="list-group-item d-flex justify-content-between gap-3"><span class="text-secondary">Role</span><span>@include('admin.users.partials.role-badge')</span></li>
            <li class="list-group-item d-flex justify-content-between gap-3"><span class="text-secondary">Account</span><x-rider-status :rider="$user" /></li>
        </ul>
    </div>

    @include('admin.users.partials.role-history')
</x-admin-layout>
