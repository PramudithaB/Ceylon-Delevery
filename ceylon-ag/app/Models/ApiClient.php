<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * An external system allowed to send stock. Its token is shown once on creation;
 * only a SHA-256 hash is kept, so a database leak doesn't reveal working tokens.
 */
class ApiClient extends Model
{
    protected $fillable = ['name', 'abilities', 'is_active', 'created_by'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'is_active' => 'boolean',
            'last_used_at' => 'datetime',
        ];
    }

    /** @return array{0: self, 1: string} the client and its plain token (show once). */
    public static function issue(string $name, User $by, array $abilities = ['items:write', 'items:read']): array
    {
        $prefix = 'cag_'.Str::lower(Str::random(8));
        $token = $prefix.'_'.Str::random(40);

        $client = new self(['name' => $name, 'abilities' => $abilities, 'is_active' => true, 'created_by' => $by->id]);
        $client->token_prefix = $prefix;
        $client->token_hash = hash('sha256', $token);
        $client->save();

        return [$client, $token];
    }

    /** Replace the token: the old one stops working at once. Returns the new plain token. */
    public function rotateToken(): string
    {
        $prefix = 'cag_'.Str::lower(Str::random(8));
        $token = $prefix.'_'.Str::random(40);

        $this->forceFill(['token_prefix' => $prefix, 'token_hash' => hash('sha256', $token)])->save();

        return $token;
    }

    public static function findByToken(?string $token): ?self
    {
        if (! $token || ! preg_match('/^(cag_[a-z0-9]{8})_[A-Za-z0-9]{40}$/', $token, $m)) {
            return null;
        }

        $client = static::where('token_prefix', $m[1])->first();

        return $client && hash_equals($client->token_hash, hash('sha256', $token)) ? $client : null;
    }

    public const ABILITIES = [
        'items:write' => 'Send item records (create batches)',
        'items:read' => 'Read products, In Warehouse items and own batches',
    ];

    public function allows(string $ability): bool
    {
        return $this->is_active && in_array($ability, $this->abilities ?? [], true);
    }

    public function syncs(): HasMany
    {
        return $this->hasMany(ApiStockSync::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
