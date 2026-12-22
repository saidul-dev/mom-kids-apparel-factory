<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a size lot's hand-written costing: an amount per piece.
 */
class ProductionCostLine extends Model
{
    /**
     * Offered in the costing dropdown when Settings has no list of its own.
     */
    public const DEFAULT_ITEMS = [
        'Fabric', 'False Fabric', 'Lace', 'Puti', 'Button', 'Elastic', 'Thread',
        'Print / Embroidery', 'Sewing (Silai)', 'Finishing / Iron', 'Poly / Packing',
    ];

    protected $fillable = [
        'production_order_id',
        'name',
        'amount',
        'sort_order',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    /**
     * The dropdown names: Settings → Company's list, one per line.
     */
    public static function itemNames(): array
    {
        $custom = collect(preg_split('/\r\n|\r|\n/', (string) CompanySetting::current()->costing_items))
            ->map(fn ($n) => trim($n))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $custom ?: self::DEFAULT_ITEMS;
    }

    public function productionOrder(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class);
    }
}
