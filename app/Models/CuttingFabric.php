<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class CuttingFabric extends Model
{
    protected $fillable = [
        'cutting_id',
        'product_id',
        'product_variant_id',
        'quantity',
        'unit_cost',
        'image_path',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'unit_cost' => 'decimal:4',
    ];

    public function cutting(): BelongsTo
    {
        return $this->belongsTo(Cutting::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function getLabelAttribute(): string
    {
        return $this->productVariant
            ? "{$this->product->name} — {$this->productVariant->label}"
            : $this->product->name;
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }
}
