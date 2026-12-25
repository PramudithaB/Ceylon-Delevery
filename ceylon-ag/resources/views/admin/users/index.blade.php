@php use App\Models\User; @endphp
<x-admin-layout title="Users" subtitle="Everyone with an account, and whether they work as Admin or Delivery Man">
    <x-slot:actions>
        <a href="{{ route('admin.riders.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-person-badge me-1"></i>Riders</a>
    </x-slot:actions>

    <x-filter-bar :action="route('admin.users.index')" dates="range" :from="$filters['from'] ?? null" :to="$filters['to'] ?? null" date-label="Registered"
                  search="q" :search-value="$filters['q'] ?? ''" search-placeholder="Name, email or phone">
        <div class="filter-field">
            <label for="f-role" class="form-label">Role</label>
            <select id="f-role" name="role" class="form-select form-select-sm" data-autosubmit>
                <option value="">All roles</option>
                @foreach($roles as $value => $label)<option value="{{ $value }}" @selected(($filters['role'] ?? null) === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="filter-field">
            <label for="f-status" class="form-label">Account</label>
            <select id="f-status" name="status" class="form-select form-select-sm" data-autosubmit>
                <option value="">Any status</option>
                @foreach(User::ACCOUNT_STATUSES as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
    </x-filter-bar>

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
                    <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Current role</th><th>Account</th><th>Registered</th><th>Change role</th><th></th></tr></thead>
                    <tbody>
                    @foreach($users as $user)
                        @php
                            $self = $user->id === auth()->id();
                            $toRider = $user->isAdmin();
                            // The server checks all of this again (UserRoleService).
                            $locked = match (true) {
                                $self => 'You cannot change your own role',
                                ! $toRider && ! $user->isApproved() => 'Approve or activate the account first',
                                default => null,
                            };
                            $question = $toRider
                                ? "Change {$user->name} from Admin to Delivery Man? They lose all Admin access now, are signed out, and must be approved before they can log in or be given parcels."
                                : "Change {$user->name} from Delivery Man to Admin? They get full access to parcels, riders, users and Finance, are signed out, and can no longer be given parcels.";
                        @endphp
                        <tr>
                            <td class="fw-semibold">{{ $user->name }}@if($self) <span class="badge text-bg-light border ms-1">You</span>@endif</td>
                            <td>{{ $user->email }}</td>
                            <td class="text-nowrap">{{ $user->phone ?: '—' }}</td>
                            <td><span @class(['badge rounded-pill', 'text-bg-primary' => $toRider, 'text-bg-secondary' => ! $toRider])>{{ $roles[$user->role] ?? 'Invalid role' }}</span></td>
                            <td><x-rider-status :rider="$user" /></td>
                            <td class="text-nowrap">{{ $user->created_at?->local()->format('d M Y') ?? '—' }}</td>
                            <td>
                                @if($locked)
                                    <span class="text-secondary"><i class="bi bi-lock me-1"></i>{{ $locked }}</span>
                                @else
                                    <form method="POST" action="{{ route('admin.users.role', $user) }}" class="d-flex gap-2 role-form" x-data="{ role: @js($user->role) }"
                                          data-confirm="{{ $question }}" data-confirm-title="Change role?" data-confirm-ok="Change role" @if($toRider) data-confirm-danger @endif>
                                        @csrf
                                        @method('PATCH')
                                        <select name="role" x-model="role" class="form-select form-select-sm" aria-label="Role for {{ $user->name }}">
                                            @foreach($roles as $value => $label)<option value="{{ $value }}" @selected($user->role === $value)>{{ $label }}</option>@endforeach
                                        </select>
                                        <button class="btn btn-ceylon btn-sm" :disabled="role === @js($user->role)">Save</button>
                                    </form>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                @if($user->isDeliveryMan())
                                    @if($user->status === User::STATUS_PENDING)
                                        <x-confirm-action :action="route('admin.delivery-men.approve', $user)" title="Approve {{ $user->name }}?" button="Approve" color="success" icon="bi-check2" :outline="false">
                                            {{ $user->name }} will be able to log in, see the parcels assigned to them and record deliveries.
                                        </x-confirm-action>
                                    @endif
                                    <a href="{{ route('admin.riders.show', $user) }}" class="btn btn-light border btn-sm">Rider profile</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($users->hasPages())<div class="card-footer bg-white">{{ $users->links() }}</div>@endif
        @endif
    </div>

    <div class="card" id="role-history">
        <div class="card-header"><i class="bi bi-clock-history me-1"></i>Role change history</div>
        @if($history->isEmpty())
            <div class="empty-state py-4"><i class="bi bi-clock-history"></i>No roles have been changed yet.</div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead><tr><th>Date and time</th><th>User</th><th>Previous role</th><th>New role</th><th>Changed by</th></tr></thead>
                    <tbody>
                    @foreach($history as $h)
                        <tr>
                            <td class="text-nowrap">{{ $h->created_at->local()->format('d M Y, h:i A') }}</td>
                            <td class="fw-semibold">{{ $h->auditable?->name ?? 'Deleted account' }}</td>
                            <td>{{ $roles[$h->old_values['role'] ?? ''] ?? '—' }}</td>
                            <td>{{ $roles[$h->new_values['role'] ?? ''] ?? '—' }}</td>
                            <td>{{ $h->user?->name ?? 'Deleted account' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($history->hasPages())<div class="card-footer bg-white">{{ $history->fragment('role-history')->links() }}</div>@endif
        @endif
    </div>
</x-admin-layout>
