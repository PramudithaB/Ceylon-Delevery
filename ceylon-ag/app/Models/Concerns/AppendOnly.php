<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * History records (status history, scan events, audit logs) are written once and
 * never changed, so the trail can be trusted.
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(function ($model): never {
            throw new LogicException(class_basename($model).' records cannot be changed.');
        });

        static::deleting(function ($model): never {
            throw new LogicException(class_basename($model).' records cannot be deleted.');
        });
    }
}
