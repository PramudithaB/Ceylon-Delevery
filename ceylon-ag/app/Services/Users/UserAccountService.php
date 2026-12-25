<?php

namespace App\Services\Users;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Accounts made and managed by an Admin on User Management. Roles change only in UserRoleService.
 * Nobody deactivates or deletes themselves, and an account with any record is never deleted.
 */
class UserAccountService
{
    use LocksAccounts;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * An Admin account is active at once. A Delivery Man waits for the usual Approve step,
     * unless the Admin approves it on the form.
     *
     * @param  array{name: string, email: string, phone: string, password: string, role: string}  $data  validated
     */
    public function create(array $data, bool $approve, User $by): User
    {
        $approved = $data['role'] === User::ROLE_ADMIN || $approve;

        return DB::transaction(function () use ($data, $approved, $by) {
            $user = new User(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'], 'password' => $data['password']]);
            $user->forceFill([
                'role' => $data['role'],
                'status' => $approved ? User::STATUS_APPROVED : User::STATUS_PENDING,
                'is_active' => $approved,
                'approved_at' => $approved ? now() : null,
                'approved_by' => $approved ? $by->id : null,
            ])->save();
            $this->audit->log('user.created', $user, new: $user->only(['name', 'email', 'phone', 'role', 'status', 'is_active']), user: $by);

            return $user;
        });
    }

    /** @param  array<string, mixed>  $data  validated name, email, phone, address */
    public function update(User $user, array $data, User $by): User
    {
        return DB::transaction(function () use ($user, $data, $by) {
            $user->fill($data);
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
            $user->save();
            $this->audit->changes('user.updated', $user, $by);

            return $user;
        });
    }

    public function setActive(User $target, bool $active, User $by): User
    {
        return DB::transaction(function () use ($target, $active, $by) {
            [$user, $actor, $locked] = $this->lockAccounts($target, $by, 'You cannot deactivate your own account.');

            if (! $user->hasValidRole() || $user->status !== User::STATUS_APPROVED) {
                throw ValidationException::withMessages(['user' => "{$user->name}'s account is not approved yet, so it can't be activated or deactivated."]);
            }
            if (! $active) {
                $this->assertAnotherAdmin($user, $locked, 'The last active Admin cannot be deactivated.');
            }

            $user->forceFill(['is_active' => $active])->save();
            $this->audit->changes($active ? 'user.activated' : 'user.deactivated', $user, $actor);

            return $user;
        });
    }

    /** Permanently delete an account that nothing refers to (for example one made by mistake). */
    public function delete(User $target, User $by): void
    {
        $keep = ValidationException::withMessages(['user' => "{$target->name} has parcel, money or activity records, which must keep their name. Nothing was deleted. Deactivate the account instead."]);

        try {
            DB::transaction(function () use ($target, $by, $keep) {
                [$user, $actor, $locked] = $this->lockAccounts($target, $by, 'You cannot delete your own account.');
                $this->assertAnotherAdmin($user, $locked, 'The last active Admin cannot be deleted.');
                if ($this->hasRecords($user)) {
                    throw $keep;
                }

                $this->audit->log('user.deleted', $user, old: $user->only(['name', 'email', 'phone', 'role', 'status', 'is_active', 'created_at']), user: $actor);
                DB::table('sessions')->where('user_id', $user->id)->delete();
                $user->delete();
            });
        } catch (QueryException $e) {
            // 23000: a record added meanwhile refers to the account. Anything else is a real fault.
            throw str_starts_with((string) $e->getCode(), '23') ? $keep : $e;
        }
    }

    /**
     * Does any table refer to this account? Read from the foreign keys themselves, so new tables are
     * covered too. That includes links the database would quietly blank ("delivered by", "deleted by",
     * audit rows), because deleting would lose who did it. Their own logins don't count.
     */
    public function hasRecords(User $user): bool
    {
        foreach (Schema::getTables(Schema::getCurrentSchemaName()) as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $key) {
                if ($key['foreign_table'] === 'users' && DB::table($table['name'])->where($key['columns'][0], $user->id)
                    ->when($table['name'] === 'audit_logs', fn ($q) => $q->where('action', 'not like', 'auth.%'))->exists()) {
                    return true;
                }
            }
        }

        // Had another role before: the role history must keep their name.
        return AuditLog::where('action', UserRoleService::ACTION)->whereMorphedTo('auditable', $user)->exists();
    }
}
