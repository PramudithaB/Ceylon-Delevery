@php use App\Models\User; @endphp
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
                        <td class="fw-semibold">{{ $h->auditable?->name ?? $h->new_values['name'] ?? 'Deleted account' }}</td>
                        <td>{{ ($h->old_values['role'] ?? '') === User::ROLE_PENDING ? 'Pending' : ($roles[$h->old_values['role'] ?? ''] ?? '—') }}</td>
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
