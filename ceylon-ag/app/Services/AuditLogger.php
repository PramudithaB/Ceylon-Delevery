<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Writes one append-only audit row. Passwords and tokens are never stored.
 */
class AuditLogger
{
    private const HIDDEN = ['password', 'remember_token', 'idempotency_key'];

    public function log(string $action, ?Model $subject = null, array $old = [], array $new = [], ?User $user = null): AuditLog
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return AuditLog::create([
            'user_id' => $user?->id ?? auth()->id(),
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'old_values' => $this->clean($old),
            'new_values' => $this->clean($new),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
        ]);
    }

    /** Log a model change after save(): only the attributes that actually changed. */
    public function changes(string $action, Model $subject, ?User $user = null): ?AuditLog
    {
        $changed = Arr::except($subject->getChanges(), ['updated_at']);

        if ($changed === []) {
            return null;
        }

        $old = array_intersect_key($subject->getPrevious(), $changed);

        return $this->log($action, $subject, $old, $changed, $user);
    }

    private function clean(array $values): ?array
    {
        $values = Arr::except($values, self::HIDDEN);

        return $values === [] ? null : array_map(
            fn ($v) => $v instanceof \BackedEnum ? $v->value : ($v instanceof \DateTimeInterface ? $v->format('Y-m-d H:i:s') : $v),
            $values
        );
    }
}
