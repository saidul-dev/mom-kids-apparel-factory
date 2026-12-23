<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pay per piece for one item at one production stage — for one size of it
 * (product_variant_id), or for the whole item (no size), which every size
 * without a rate of its own is paid at.
 */
class PieceRate extends Model
{
    /**
     * Production stages paid by the piece (a subset of
     * ProductionOrder::STAGES — cutting isn't).
     */
    public const STAGES = ['sewing', 'finishing', 'packing'];

    protected $fillable = [
        'product_id',
        'product_variant_id',
        'stage',
        'rate',
    ];

    protected $casts = [
        'rate' => 'decimal:2',
    ];

    /** What one piece of this item (in this size) pays at a stage; null if it isn't paid by the piece. */
    public static function rateFor(int $productId, ?int $variantId, string $stage): ?float
    {
        $rates = static::where('product_id', $productId)->where('stage', $stage)
            ->where(fn ($q) => $q->whereNull('product_variant_id')->when($variantId, fn ($q) => $q->orWhere('product_variant_id', $variantId)))
            ->pluck('rate', 'product_variant_id');

        $rate = ($variantId ? $rates[$variantId] ?? null : null) ?? $rates[''] ?? null;

        return $rate === null ? null : (float) $rate;
    }

    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
