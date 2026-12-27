<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * One garment lot — one size of one production, or of an opening /
 * purchase entry. Its number starts with the product's code (P-001-01-16),
 * so the bundle's label says which item, which production and which size.
 * Stock of a lot is the sum of its movements per Site; its pieces leave
 * at the lot's own cost.
 */
class Lot extends Model
{
    public const SOURCES = ['production', 'opening', 'purchase'];

    protected $fillable = [
        'lot_no',
        'base_no',
        'product_id',
        'product_variant_id',
        'production_order_id',
        'source',
        'unit_cost',
        'price',
    ];

    protected $casts = [
        'unit_cost' => 'decimal:4',
        'price' => 'decimal:2',
    ];

    /**
     * The next production number for a product: its code + a running
     * number, two digits until it needs more — P-001-01, P-001-02 … P-001-100.
     */
    public static function nextBaseNo(Product $product): string
    {
        $prefix = $product->sku.'-';
        $max = static::where('product_id', $product->id)
            ->where('base_no', 'like', $prefix.'%')
            ->pluck('base_no')
            ->map(fn ($no) => preg_match('/^\d+$/', $n = substr($no, strlen($prefix))) ? (int) $n : 0)
            ->max() ?? 0;

        return $prefix.str_pad((string) ($max + 1), 2, '0', STR_PAD_LEFT);
    }

    /**
     * The base no a person typed: blank is the item's next number, a bare
     * number gets the item code in front (2 → P-001-02), anything else is
     * kept as written.
     */
    public static function baseFromInput(Product $product, ?string $input): string
    {
        $input = trim((string) $input);

        if ($input === '') {
            return static::nextBaseNo($product);
        }

        return preg_match('/^\d+$/', $input)
            ? $product->sku.'-'.str_pad($input, 2, '0', STR_PAD_LEFT)
            : $input;
    }

    /** The lot number of one size: base no + size — P-001-01-16-18-20. */
    public static function numberFor(string $baseNo, ?ProductVariant $variant): string
    {
        return $baseNo.'-'.static::sizeSuffix($variant);
    }

    public static function sizeSuffix(?ProductVariant $variant): string
    {
        return $variant ? Str::upper(Str::slug($variant->label)) : 'STD';
    }

    public function balanceAt(int $siteId): float
    {
        return (float) (static::balancesAt($siteId, [$this->id])[$this->id] ?? 0);
    }

    /** On-hand pieces of each lot at a Site: [lot_id => qty]. */
    public static function balancesAt(int $siteId, array $lotIds): Collection
    {
        return StockMovement::where('site_id', $siteId)
            ->whereIn('lot_id', $lotIds)
            ->selectRaw("lot_id, SUM(CASE WHEN direction = 'in' THEN quantity ELSE -quantity END) as balance")
            ->groupBy('lot_id')
            ->pluck('balance', 'lot_id')
            ->map(fn ($b) => (float) $b);
    }

    /**
     * The lot's cost per piece: weighted average of what came into it with
     * a cost (one costing for a cutting lot; several batches can differ for
     * a production finished in parts).
     */
    public function refreshCost(): void
    {
        $totals = $this->movements()->where('direction', 'in')->whereNotNull('unit_cost')
            ->selectRaw('SUM(quantity * unit_cost) as cost_sum, SUM(quantity) as qty_sum')->first();

        if ($totals && (float) $totals->qty_sum > 0) {
            $this->update(['unit_cost' => round((float) $totals->cost_sum / (float) $totals->qty_sum, 4)]);
        }
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function productionOrder(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function getSizeLabelAttribute(): ?string
    {
        return $this->productVariant?->label;
    }

    /** "P-001-01-16 · Panjabi · 16" */
    public function getLabelAttribute(): string
    {
        return collect([$this->lot_no, $this->product?->name, $this->size_label])->filter()->implode(' · ');
    }
}
