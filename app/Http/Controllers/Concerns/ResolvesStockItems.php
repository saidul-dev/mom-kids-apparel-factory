<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Lot;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Site;
use App\Models\StockMovement;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Shared "product-{id}" / "variant-{id}" item picker used by the
 * Purchase, Production and Sales Order screens — same option shape and
 * encoding as the Stock Transfer cart, so the existing Alpine carts
 * (purchaseCart/saleCart/transferCart) work unchanged.
 */
trait ResolvesStockItems
{
    /**
     * Every active simple product / variant as a picker option. With a
     * $siteId each option carries its live balance there; $inStockOnly
     * additionally drops anything with nothing on hand; $type limits it
     * to one Product::TYPES key (raw_material / finished_good), and
     * $materialKind to one Product::MATERIAL_KINDS key (fabric / accessory).
     */
    protected function stockItemOptions(?int $siteId = null, bool $inStockOnly = false, ?string $type = null, ?string $materialKind = null): Collection
    {
        $products = Product::with('stockUnit')
            ->where('status', true)->where('has_variants', false)
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($materialKind, fn ($q) => $q->where('material_kind', $materialKind))
            ->orderBy('name')->get();

        $variants = ProductVariant::with(['product.stockUnit', 'attributeValues'])
            ->where('status', true)
            ->whereHas('product', fn ($q) => $q->where('status', true)->where('has_variants', true)
                ->when($type, fn ($q) => $q->where('type', $type))
                ->when($materialKind, fn ($q) => $q->where('material_kind', $materialKind)))
            ->get();

        $simpleBalances = collect();
        $variantBalances = collect();

        if ($siteId) {
            $simpleBalances = StockMovement::where('site_id', $siteId)
                ->whereIn('product_id', $products->pluck('id'))
                ->whereNull('product_variant_id')
                ->selectRaw("product_id, SUM(CASE WHEN direction = 'in' THEN quantity ELSE -quantity END) as balance")
                ->groupBy('product_id')
                ->pluck('balance', 'product_id');

            $variantBalances = StockMovement::where('site_id', $siteId)
                ->whereIn('product_variant_id', $variants->pluck('id'))
                ->selectRaw("product_variant_id, SUM(CASE WHEN direction = 'in' THEN quantity ELSE -quantity END) as balance")
                ->groupBy('product_variant_id')
                ->pluck('balance', 'product_variant_id');
        }

        $options = collect();

        foreach ($products as $p) {
            $options->push([
                'id' => "product-{$p->id}",
                'name' => "{$p->name} ({$p->sku})",
                'unit' => $p->stockUnit?->short_name,
                'balance' => round((float) ($simpleBalances[$p->id] ?? 0), 4),
                'cost' => round((float) $p->estimated_cost, 2),
                'price' => round((float) $p->selling_price, 2),
            ]);
        }

        foreach ($variants as $v) {
            $options->push([
                'id' => "variant-{$v->id}",
                'name' => "{$v->product->name} — {$v->label} ({$v->sku})",
                'unit' => $v->product->stockUnit?->short_name,
                'balance' => round((float) ($variantBalances[$v->id] ?? 0), 4),
                'cost' => round((float) ($v->estimated_cost ?? $v->product->estimated_cost), 2),
                'price' => round((float) ($v->selling_price ?? $v->product->selling_price), 2),
            ]);
        }

        if ($inStockOnly) {
            $options = $options->filter(fn ($o) => $o['balance'] > 0);
        }

        return $options->sortBy('name')->values();
    }

    /**
     * Garments are stocked, moved and sold by lot: one picker option per lot
     * of an active garment — "lot-{id}", named "P-001-01-16 · Panjabi · 16",
     * with its stock at $siteId, its cost and its wholesale price.
     */
    protected function lotOptions(int $siteId, bool $inStockOnly = false): Collection
    {
        $lots = Lot::with(['product.stockUnit', 'productVariant.attributeValues'])
            ->whereHas('product', fn ($q) => $q->where('status', true)->where('type', 'finished_good'))
            ->orderByDesc('id')
            ->get();
        $balances = Lot::balancesAt($siteId, $lots->pluck('id')->all());

        $options = $lots->map(fn (Lot $lot) => [
            'id' => "lot-{$lot->id}",
            'lot_no' => $lot->lot_no,
            'name' => $lot->label,
            'unit' => $lot->product->stockUnit?->short_name,
            'balance' => round((float) ($balances[$lot->id] ?? 0), 4),
            'cost' => round((float) $lot->unit_cost, 2),
            'price' => $lot->price !== null ? round((float) $lot->price, 2) : null,
        ]);

        if ($inStockOnly) {
            $options = $options->filter(fn ($o) => $o['balance'] > 0);
        }

        return $options->values();
    }

    /**
     * What a stock screen can move at a Site: fabric & accessories as
     * items, garments as lots.
     */
    protected function movableOptions(int $siteId, bool $inStockOnly = false): Collection
    {
        return $this->stockItemOptions($siteId, $inStockOnly, 'raw_material')
            ->concat($this->lotOptions($siteId, $inStockOnly))
            ->values();
    }

    /** On-hand at a Site — of the lot when there is one, else of the item. */
    protected function onHand(int $siteId, Product $product, ?ProductVariant $variant, ?Lot $lot): float
    {
        return $lot ? $lot->balanceAt($siteId) : StockMovement::balanceFor($product->id, $variant?->id, $siteId);
    }

    /** What one unit leaves at: the lot's cost, else the item's average. */
    protected function unitCostOf(Product $product, ?ProductVariant $variant, ?Lot $lot): float
    {
        return $lot ? (float) $lot->unit_cost : $this->averageCost($product, $variant);
    }

    /**
     * Split the "product-{id}"/"variant-{id}"/"lot-{id}" picker value back
     * into [Product, ?ProductVariant, ?Lot] — the lot only for "lot-".
     */
    protected function resolveItem(?string $item): array
    {
        if (! $item || ! str_contains($item, '-')) {
            return [null, null, null];
        }

        [$kind, $id] = explode('-', $item, 2);

        if ($kind === 'lot') {
            $lot = Lot::with(['product', 'productVariant'])
                ->whereHas('product', fn ($q) => $q->where('status', true))
                ->find($id);

            return $lot ? [$lot->product, $lot->productVariant, $lot] : [null, null, null];
        }

        if ($kind === 'product') {
            return [Product::where('status', true)->where('has_variants', false)->find($id), null, null];
        }

        if ($kind === 'variant') {
            $variant = ProductVariant::with('product')->where('status', true)->find($id);

            return [$variant?->product, $variant, null];
        }

        return [null, null, null];
    }

    protected function itemLabel(Product $product, ?ProductVariant $variant): string
    {
        return $variant ? "{$product->name} — {$variant->label}" : $product->name;
    }

    /**
     * An item's current weighted-average cost — what every "out" movement
     * is valued at. Never taken from the client.
     */
    protected function averageCost(Product $product, ?ProductVariant $variant): float
    {
        return (float) ($variant->estimated_cost ?? $product->estimated_cost);
    }

    /**
     * Validate picker rows against stock at $site and capture each one's
     * current average cost. $field is the request key, for error messages.
     */
    protected function resolveMaterials(array $rows, Site $site, string $field): array
    {
        $materials = [];

        foreach ($rows as $i => $row) {
            [$product, $variant] = $this->resolveItem($row['item']);

            if (! $product || ! $product->isRawMaterial()) {
                throw ValidationException::withMessages(["{$field}.{$i}.item" => 'Pick a raw material.']);
            }

            $balance = StockMovement::balanceFor($product->id, $variant?->id, $site->id);

            if ((float) $row['quantity'] > $balance) {
                throw ValidationException::withMessages([
                    "{$field}.{$i}.quantity" => "{$this->itemLabel($product, $variant)}: only {$balance} in stock at {$site->name}.",
                ]);
            }

            $materials[] = [
                'product' => $product,
                'variant' => $variant,
                'quantity' => (float) $row['quantity'],
                'unit_cost' => $this->averageCost($product, $variant),
            ];
        }

        return $materials;
    }
}
