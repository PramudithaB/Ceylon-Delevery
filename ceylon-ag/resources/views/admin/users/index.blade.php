@php use App\Models\User; @endphp
<x-admin-layout title="Users" subtitle="Everyone with an account, and whether they work as Admin or Delivery Man">
    <x-slot:actions>
        <a href="{{ route('admin.riders.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-person-badge me-1"></i>Riders</a>
        <a href="{{ route('admin.users.create') }}" class="btn btn-ceylon btn-sm"><i class="bi bi-person-plus me-1"></i>Create new user</a>
    </x-slot:actions>

    <x-filter-bar :action="route('admin.users.index')" dates="range" :from="$filters['from'] ?? null" :to="$filters['to'] ?? null" date-label="Registered"
                  search="q" :search-value="$filters['q'] ?? ''" search-placeholder="Name, email or phone">
        <div class="filter-field">
            <label for="f-role" class="form-label">Role</label>
            <select id="f-role" name="role" class="form-select form-select-sm" data-autosubmit>
                <option value="">All users</option>
                <option value="{{ User::ROLE_PENDING }}" @selected(($filters['role'] ?? null) === User::ROLE_PENDING)>Pending role assignment</option>
                @foreach($roles as $value => $label)<option value="{{ $value }}" @selected(($filters['role'] ?? null) === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="filter-field">
            <label for="f-status" class="form-label">Account</label>
            <select id="f-status" name="status" class="form-select form-select-sm" data-autosubmit>
                <option value="">Any status</option>
                @foreach(User::ACCOUNT_STATUSES as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $value === 'inactive' ? 'Inactive' : $label }}</option>@endforeach
            </select>
        </div>
    </x-filter-bar>

    <div class="card border-warning mb-3" id="pending-registrations">
        <div class="card-header d-flex align-items-center">
            <span class="me-auto"><i class="bi bi-person-plus me-1"></i>Pending user registrations</span>
            @if($waiting->total())<span class="badge text-bg-warning">{{ number_format($waiting->total()) }}</span>@endif
        </div>
        @if($waiting->isEmpty())
            <div class="empty-state py-4"><i class="bi bi-person-check"></i>No new registrations are waiting for a role.</div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Registered</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @foreach($waiting as $user)
                        <tr>
                            <td class="fw-semibold">{{ $user->name }}</td>
                            <td>{{ $user->email }}</td>
                            <td class="text-nowrap">{{ $user->phone ?: '—' }}</td>
                            <td class="text-nowrap">{{ $user->created_at?->local()->format('d M Y, h:i A') ?? '—' }}</td>
                            <td><x-rider-status :rider="$user" /></td>
                            <td class="text-end text-nowrap">
                                @include('admin.users.partials.assign-role')
                                @include('admin.users.partials.reject')
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($waiting->hasPages())<div class="card-footer bg-white">{{ $waiting->fragment('pending-registrations')->links() }}</div>@endif
        @endif
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><x-stat-card label="All users" :value="number_format($summary['total'])" icon="bi-people" :href="route('admin.users.index')" /></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Admins" :value="number_format($summary['admins'])" icon="bi-shield-check" color="primary" :href="route('admin.users.index', ['role' => User::ROLE_ADMIN])" /></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Delivery Men" :value="number_format($summary['riders'])" icon="bi-person-badge" :href="route('admin.users.index', ['role' => User::ROLE_DELIVERY_MAN])" /></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Pending approval" :value="number_format($summary['pending'])" icon="bi-hourglass-split" color="warning" :href="route('admin.users.index', ['status' => 'pending'])" /></div>
    </div>

    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between"><span><i class="bi bi-people me-1"></i>Users</span><span class="small text-secondary">{{ number_format($users->total()) }} {{ Str::plural('user', $users->total()) }}</span></div>
        @if($users->isEmpty())
            <div class="empty-state"><i class="bi bi-people"></i>No users match.</div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Account</th><th>Registered</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    @foreach($users as $user)
                        <tr>
                            <td class="text-secondary">{{ $user->id }}</td>
                            <td class="fw-semibold"><a href="{{ route('admin.users.show', $user) }}" class="text-decoration-none">{{ $user->name }}</a>@if($user->is(auth()->user())) <span class="badge text-bg-light border ms-1">You</span>@endif</td>
                            <td>{{ $user->email }}</td>
                            <td class="text-nowrap">{{ $user->phone ?: '—' }}</td>
                            <td>@include('admin.users.partials.role-badge')</td>
                            <td><x-rider-status :rider="$user" /></td>
                            <td class="text-nowrap">{{ $user->created_at?->local()->format('d M Y') ?? '—' }}</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.users.show', $user) }}" class="btn btn-light border btn-sm">View</a>
                                @include('admin.users.partials.actions')
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($users->hasPages())<div class="card-footer bg-white">{{ $users->links() }}</div>@endif
        @endif
    </div>

    @include('admin.users.partials.role-history')
</x-admin-layout>
