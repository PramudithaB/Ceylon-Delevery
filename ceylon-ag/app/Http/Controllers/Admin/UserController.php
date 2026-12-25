<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StockUnitStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Users\UserAccountService;
use App\Services\Users\UserRoleService;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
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
            'role' => ['nullable', Rule::in([User::ROLE_PENDING, ...array_keys(UserRoleService::ROLES)])],
            'status' => ['nullable', Rule::in(array_keys(User::ACCOUNT_STATUSES))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]));

        $users = User::query()
            ->when($filters['q'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")))
            ->when($filters['role'] ?? null, fn ($q, $role) => $role === User::ROLE_PENDING ? $q->awaitingRole() : $q->where('role', $role))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->accountStatus($status))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', LocalTime::startOfDay($d)))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<', LocalTime::dayRange($d)[1]))
            ->latest('created_at')->latest('id')
            ->paginate(25)->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'filters' => $filters,
            'roles' => UserRoleService::ROLES,
            // New registrations, always on top whatever the filters are.
            'waiting' => User::awaitingRole()->latest('created_at')->latest('id')->paginate(10, ['*'], 'waiting')->withQueryString(),
            'summary' => [
                'total' => User::count(),
                'admins' => User::where('role', User::ROLE_ADMIN)->count(),
                'riders' => User::deliveryMen()->count(),
                'pending' => User::accountStatus('pending')->count(),
            ],
            'history' => $this->roleHistory()->paginate(10, ['*'], 'history')->withQueryString(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', User::class);

        return view('admin.users.create', ['roles' => UserRoleService::ROLES]);
    }

    public function store(StoreUserRequest $request, UserAccountService $accounts): RedirectResponse
    {
        $user = $accounts->create($request->safe()->only(['name', 'email', 'phone', 'password', 'role']), $request->boolean('approve'), $request->user());
        $role = UserRoleService::ROLES[$user->role];

        // No filters, newest first: the new user is the first row.
        return redirect()->route('admin.users.index')->with('status', "{$user->name}'s {$role} account was created. ".($user->isApproved()
            ? 'They can log in now.'
            : 'Approve it before they can log in or be given parcels.'));
    }

    public function show(User $user): View
    {
        $this->authorize('view', $user);

        return view('admin.users.show', [
            'user' => $user->load('approver:id,name'),
            'roles' => UserRoleService::ROLES,
            'lastLogin' => AuditLog::where('action', 'auth.login')->where('user_id', $user->id)->latest('id')->first()?->created_at,
            'history' => $this->roleHistory()->whereMorphedTo('auditable', $user)->paginate(10, ['*'], 'history'),
        ]);
    }

    public function edit(User $user): View
    {
        $this->authorize('update', $user);

        return view('admin.users.edit', ['user' => $user]);
    }

    /** Contact details only. The role, status and password are never read here. */
    public function update(Request $request, User $user, UserAccountService $accounts): RedirectResponse
    {
        $this->authorize('update', $user);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email:rfc', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+() .-]{7,20}$/'],
            'address' => ['nullable', 'string', 'max:500'],
        ], ['phone.regex' => 'Enter a valid phone number.', 'email.unique' => 'Another account already uses this email.']);
        $accounts->update($user, $data, $request->user());

        return redirect()->route('admin.users.show', $user)->with('status', "{$user->name}'s details were saved.");
    }

    public function activate(Request $request, User $user, UserAccountService $accounts): RedirectResponse
    {
        $this->authorize('deactivate', $user);
        $user = $accounts->setActive($user, true, $request->user());

        return back()->with('status', "{$user->name} is active again and can log in.");
    }

    public function deactivate(Request $request, User $user, UserAccountService $accounts): RedirectResponse
    {
        $this->authorize('deactivate', $user);
        $user = $accounts->setActive($user, false, $request->user());
        $out = $user->riderParcels()->where('status', StockUnitStatus::Shipping->value)->count();

        return back()->with('status', "{$user->name} is deactivated and can no longer log in."
            .($out ? " {$out} ".str('parcel')->plural($out).' still out with them: reassign on Assign Parcels.' : ''));
    }

    public function destroy(Request $request, User $user, UserAccountService $accounts): RedirectResponse
    {
        $this->authorize('delete', $user);
        $request->validate(['confirm' => ['required', Rule::in([$user->email])]], ['confirm.*' => "Confirm the delete of {$user->name}."]);
        $accounts->delete($user, $request->user());

        return redirect()->route('admin.users.index')->with('status', "{$user->name}'s account was deleted. The delete is in the audit log.");
    }

    /** @return Builder<AuditLog> */
    private function roleHistory(): Builder
    {
        return AuditLog::whereIn('action', [UserRoleService::ASSIGNED, UserRoleService::ACTION])->with(['user:id,name', 'auditable'])->latest('id');
    }

    /** The first role of a new registration: Admin or Delivery Man. */
    public function assignRole(Request $request, User $user, UserRoleService $roles): RedirectResponse
    {
        $this->authorize('assignRole', $user);
        $user = $roles->assign($user, $this->role($request), $request->user());

        return back()->with('status', $user->isAdmin()
            ? "{$user->name} is now an Admin and can log in."
            : "{$user->name} is now a Delivery Man, waiting for approval. Approve the account before they can log in or be given parcels.");
    }

    private function role(Request $request): string
    {
        return $request->validate(['role' => ['required', 'string', Rule::in(array_keys(UserRoleService::ROLES))]],
            ['role.*' => 'Choose Admin or Delivery Man.'])['role'];
    }

    public function updateRole(Request $request, User $user, UserRoleService $roles): RedirectResponse
    {
        $this->authorize('changeRole', $user);
        $user = $roles->change($user, $this->role($request), $request->user());

        return back()->with('status', $user->isAdmin()
            ? "{$user->name} is now an Admin. They were signed out and will see the Admin dashboard at their next login."
            : "{$user->name} is now a Delivery Man, waiting for approval. Approve the account before they can log in or be given parcels.");
    }
}
