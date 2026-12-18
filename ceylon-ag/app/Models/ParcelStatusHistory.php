<?php

namespace App\Models;

use App\Enums\ParcelStatus;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParcelStatusHistory extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected $table = 'parcel_status_history';

    protected $fillable = ['parcel_id', 'from_status', 'to_status', 'user_id', 'warehouse_id', 'location', 'notes'];

    protected function casts(): array
    {
        return [
            'from_status' => ParcelStatus::class,
            'to_status' => ParcelStatus::class,
            'created_at' => 'datetime',
        ];
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
