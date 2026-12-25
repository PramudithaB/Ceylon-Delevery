<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Users\UserRoleService;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** User Management: every registered account and its role. Admins only (admin middleware + UserPolicy). */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);
        $filters = array_filter($request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(array_keys(UserRoleService::ROLES))],
            'status' => ['nullable', Rule::in(array_keys(User::ACCOUNT_STATUSES))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]));

        $users = User::query()
            ->when($filters['q'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")))
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->accountStatus($status))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', LocalTime::startOfDay($d)))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<', LocalTime::dayRange($d)[1]))
            ->latest('created_at')->latest('id')
            ->paginate(25)->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'filters' => $filters,
            'roles' => UserRoleService::ROLES,
            'summary' => [
                'total' => User::count(),
                'admins' => User::where('role', User::ROLE_ADMIN)->count(),
                'riders' => User::deliveryMen()->count(),
                'pending' => User::where('status', User::STATUS_PENDING)->count(),
            ],
            'history' => AuditLog::where('action', UserRoleService::ACTION)->with(['user:id,name', 'auditable'])
                ->latest('id')->paginate(10, ['*'], 'history')->withQueryString(),
        ]);
    }

    public function updateRole(Request $request, User $user, UserRoleService $roles): RedirectResponse
    {
        $this->authorize('changeRole', $user);
        $data = $request->validate(['role' => ['required', 'string', Rule::in(array_keys(UserRoleService::ROLES))]],
            ['role.*' => 'Choose Admin or Delivery Man.']);

        $user = $roles->change($user, $data['role'], $request->user());

        return back()->with('status', $user->isAdmin()
            ? "{$user->name} is now an Admin. They were signed out and will see the Admin dashboard at their next login."
            : "{$user->name} is now a Delivery Man, waiting for approval. Approve the account before they can log in or be given parcels.");
    }
}
