<?php

namespace App\Services\Users;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

trait LocksAccounts
{
    /**
     * Call inside a transaction, before changing $target. Locks every Admin and the account in one
     * order, so two Admins removing each other at the same moment wait for each other, then checks
     * $by again from the locked row: still an active Admin, and not acting on themselves.
     *
     * @return array{0: User, 1: User, 2: Collection<int, User>} the account, the Admin, all locked rows
     */
    private function lockAccounts(User $target, User $by, string $ownAccount): array
    {
        $locked = User::where('role', User::ROLE_ADMIN)->orWhereIn('id', [$target->id, $by->id])
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $user = $locked[$target->id] ?? throw ValidationException::withMessages(['user' => 'This account no longer exists.']);
        $actor = $locked[$by->id] ?? null;

        if (! $actor?->isAdmin() || ! $actor->isApproved()) {
            throw new AuthorizationException('Only an active Admin can manage users.');
        }
        if ($user->id === $actor->id) {
            throw new AuthorizationException($ownAccount);
        }

        return [$user, $actor, $locked];
    }

    /** @param  Collection<int, User>  $locked */
    private function assertAnotherAdmin(User $user, Collection $locked, string $message): void
    {
        if ($user->isAdmin() && ! $locked->contains(fn (User $u) => $u->id !== $user->id && $u->isAdmin() && $u->isApproved())) {
            throw ValidationException::withMessages(['user' => $message]);
        }
    }
}
