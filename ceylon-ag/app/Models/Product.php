<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'sku', 'barcode', 'size', 'description', 'price',
        'image_path', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function parcelItems(): HasMany
    {
        return $this->hasMany(ParcelItem::class);
    }

    public function stockUnits(): HasMany
    {
        return $this->hasMany(StockUnit::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** A product can only be put on a parcel once the Admin has set its price. */
    public function isSellable(): bool
    {
        return $this->is_active && $this->price !== null;
    }

    /** Seeded images live in public/images; uploaded ones on the public disk. */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if (! $this->image_path) {
                return null;
            }

            return str_starts_with($this->image_path, 'images/')
                ? asset($this->image_path)
                : Storage::disk('public')->url($this->image_path);
        });
    }
}
