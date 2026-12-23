<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CompanySetting;
use App\Models\Lot;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Site;
use App\Models\StockMovement;
use App\Support\CompressedImage;
use App\Models\StockTransfer;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:inventory.view', only: ['index', 'barcode', 'history']),
            new Middleware('permission:inventory.create', only: ['create', 'store', 'nextSku']),
            new Middleware('permission:inventory.edit', only: ['edit', 'update', 'toggleStatus']),
            new Middleware('permission:inventory.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request)
    {
        $type = array_key_exists($request->get('type'), Product::TYPES) ? $request->get('type') : null;
        // Fabric / Accessory only narrows the raw-material list.
        $kind = $type === 'raw_material' && array_key_exists($request->get('kind'), Product::MATERIAL_KINDS) ? $request->get('kind') : null;

        $products = Product::with(['category', 'brand', 'stockUnit'])
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($kind, fn ($q) => $q->where('material_kind', $kind))
            ->when($request->filled('q'), fn ($q) => $q->where(function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->q}%")
                    ->orWhere('sku', 'like', "%{$request->q}%")
                    ->orWhere('barcode', 'like', "%{$request->q}%");
            }))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $typeCounts = Product::selectRaw('type, COUNT(*) as total')->groupBy('type')->pluck('total', 'type');
        $kindCounts = Product::where('type', 'raw_material')->selectRaw('material_kind, COUNT(*) as total')
            ->groupBy('material_kind')->pluck('total', 'material_kind');

        // Garments: pieces on hand across all sites, summed from their lots.
        $garmentStock = $type === 'finished_good'
            ? StockMovement::whereIn('product_id', $products->pluck('id'))
                ->selectRaw("product_id, SUM(CASE WHEN direction = 'in' THEN quantity ELSE -quantity END) as qty")
                ->groupBy('product_id')->pluck('qty', 'product_id')
            : collect();
        if ($type === 'finished_good') {
            $products->load('variants.attributeValues');
        }

        return view('admin.products.index', compact('products', 'type', 'kind', 'typeCounts', 'kindCounts', 'garmentStock'));
    }

    public function create()
    {
        return view('admin.products.create', $this->formOptions());
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);
        $variants = $validated['has_variants'] ? $this->validateVariants($request, null) : [];
        $stock = $this->validatedStock($request);

        if ($request->hasFile('image')) {
            $validated['image_path'] = CompressedImage::store($request->file('image'), 'products');
        }

        $product = DB::transaction(function () use ($validated, $variants, $stock) {
            $validated['sku'] = filled($validated['sku'] ?? null) ? $validated['sku'] : Product::nextSku($validated['name']);
            $product = Product::create(collect($validated)->except(['image', 'gallery_images', 'remove_gallery_ids'])->all());
            if (blank($product->barcode)) {
                $product->update(['barcode' => Product::internalBarcode('20', $product->id)]);
            }
            $rowVariants = $product->has_variants ? $this->syncVariants($product, $variants) : [];
            $this->syncGalleryImages($product, $validated);
            $this->applyStock($product, $stock, $variants, $rowVariants);

            return $product;
        });

        return redirect()->route('products.index', ['type' => $product->type])->with('success', "\"{$product->name}\" created.");
    }

    public function edit(Product $product)
    {
        $product->load('variants.attributeValues', 'images');

        return view('admin.products.edit', array_merge([
            'product' => $product,
            'hasCostHistory' => $product->stockMovements()->exists(),
            'stockBalances' => $this->stockBalances($product),
        ], $this->formOptions()));
    }

    public function update(Request $request, Product $product)
    {
        $validated = $this->validated($request, $product);
        $variants = $validated['has_variants'] ? $this->validateVariants($request, $product) : [];
        $stock = $this->validatedStock($request);

        // SKU isn't editable on the form — keep the existing one.
        if (blank($validated['sku'] ?? null)) {
            unset($validated['sku']);
        }

        // Barcode left blank → auto (also fills products made before auto barcodes).
        if (blank($validated['barcode'] ?? null)) {
            $validated['barcode'] = $product->barcode ?: Product::internalBarcode('20', $product->id);
        }

        // Estimated cost is only a manual starting reference before this
        // product has any stock movement history — once it does, cost is
        // auto-maintained by StockMovement::recalculateAverageCost() and
        // this form's (readonly) field must not overwrite it.
        if ($product->stockMovements()->exists()) {
            unset($validated['estimated_cost']);
        }

        if ($request->boolean('remove_image') && $product->image_path) {
            Storage::disk('public')->delete($product->image_path);
            $validated['image_path'] = null;
        }

        if ($request->hasFile('image')) {
            if ($product->image_path) {
                Storage::disk('public')->delete($product->image_path);
            }
            $validated['image_path'] = CompressedImage::store($request->file('image'), 'products');
        }

        DB::transaction(function () use ($product, $validated, $variants, $stock) {
            $product->update(collect($validated)->except(['image', 'remove_image', 'gallery_images', 'remove_gallery_ids'])->all());

            $rowVariants = [];
            if ($product->has_variants) {
                $rowVariants = $this->syncVariants($product, $variants);
            } else {
                // Feature turned off — drop any existing variants and their
                // links; sizes that have lots are only switched off.
                $product->variants()->each(function (ProductVariant $variant) {
                    if (Lot::where('product_variant_id', $variant->id)->exists()) {
                        $variant->update(['status' => false]);

                        return;
                    }
                    $variant->attributeValues()->detach();
                    $variant->delete();
                });
            }

            $this->syncGalleryImages($product, $validated);
            $this->applyStock($product, $stock, $variants, $rowVariants);
        });

        return redirect()->route('products.index', ['type' => $product->type])->with('success', "\"{$product->name}\" updated.");
    }

    /**
     * Live SKU preview for the product form while the name is typed — the
     * same rule store() applies on save.
     */
    public function nextSku(Request $request)
    {
        return response()->json(['sku' => Product::nextSku((string) $request->query('name', ''))]);
    }

    public function toggleStatus(Product $product)
    {
        $product->update(['status' => ! $product->status]);

        return back()->with('success', "Product \"{$product->name}\" is now ".($product->status ? 'active' : 'inactive').'.');
    }

    /**
     * Lot labels for the bundles: a CODE128 barcode of the lot no (it has
     * letters and dashes), with the item, size and wholesale price.
     */
    public function barcode(Request $request)
    {
        $lots = Lot::with(['product', 'productVariant.attributeValues'])
            ->whereHas('product', fn ($q) => $q->where('status', true))
            ->orderByDesc('id')
            ->get()
            ->map(fn (Lot $lot) => [
                'id' => $lot->id,
                'name' => $lot->label,
                'value' => $lot->lot_no,
                'item' => $lot->product->name.($lot->size_label ? ' · '.$lot->size_label : ''),
                'price' => $lot->price !== null ? number_format($lot->price, 2) : null,
            ]);

        return view('admin.products.barcode', [
            'products' => $lots,
            'selected' => $request->integer('lot') ?: null,
            'companyName' => CompanySetting::current()->name,
        ]);
    }

    /**
     * Stock ledger for one product: every StockMovement row across its
     * variants, newest first — the audit trail current-balance-only
     * reports (Stock Report) can't answer ("why did this drop?", "what did
     * we pay this batch at?").
     */
    public function history(Request $request, Product $product)
    {
        $product->load(['stockUnit', 'variants.attributeValues']);
        $sites = Site::where('status', true)->orderBy('name')->get(['id', 'name']);
        $siteId = $request->filled('site_id') ? $request->integer('site_id') : null;

        $movements = StockMovement::with(['productVariant.attributeValues', 'site', 'createdBy'])
            ->where('product_id', $product->id)
            ->when($siteId, fn ($q) => $q->where('site_id', $siteId))
            ->orderByDesc('moved_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $this->attachReferenceLabels($movements->getCollection());

        $currentStock = $this->currentStockBreakdown($product, $siteId);
        $totalStock = $currentStock->sum('balance');
        $totalCostValuation = $currentStock->sum('cost_valuation');
        $totalSaleValuation = $currentStock->sum('sale_valuation');

        return view('admin.products.history', compact(
            'product', 'movements', 'sites', 'siteId',
            'currentStock', 'totalStock', 'totalCostValuation', 'totalSaleValuation'
        ));
    }

    /**
     * On-hand balance per Site (and per Variant, for variable products),
     * so the ledger page answers "how much is there right now?" alongside
     * "how did it get there?" — not just aggregate movement rows. Rows
     * that have netted to zero are dropped; a site/variant combo with no
     * stock left isn't "current stock." Valuations use each variant's own
     * cost/selling price (falling back to the parent product's), same as
     * the Stock Report's group-row valuation.
     */
    protected function currentStockBreakdown(Product $product, ?int $siteId)
    {
        $rows = StockMovement::where('product_id', $product->id)
            ->when($siteId, fn ($q) => $q->where('site_id', $siteId))
            ->selectRaw("site_id, product_variant_id, SUM(CASE WHEN direction = 'in' THEN quantity ELSE -quantity END) as balance")
            ->groupBy('site_id', 'product_variant_id')
            ->having('balance', '!=', 0)
            ->get();

        $siteNames = Site::whereIn('id', $rows->pluck('site_id')->unique())->pluck('name', 'id');
        $variants = $product->variants->keyBy('id');

        return $rows->map(function ($row) use ($siteNames, $variants, $product) {
            $variant = $row->product_variant_id ? $variants[$row->product_variant_id] : null;
            $balance = (float) $row->balance;
            $costPrice = (float) ($variant?->estimated_cost ?? $product->estimated_cost);
            $salePrice = (float) ($variant?->selling_price ?? $product->selling_price);

            return (object) [
                'site' => $siteNames[$row->site_id] ?? '—',
                'variant' => $variant?->label,
                'balance' => $balance,
                'cost_price' => $costPrice,
                'sale_price' => $salePrice,
                'cost_valuation' => $balance * $costPrice,
                'sale_valuation' => $balance * $salePrice,
            ];
        })->sortBy(['site', 'variant'])->values();
    }

    /**
     * Human label + a link to the source document for each movement's
     * polymorphic reference (null for adjustment/initial-stock rows, which
     * carry no document — just a reason/note).
     */
    protected function attachReferenceLabels($movements): void
    {
        $refs = [
            StockTransfer::class => fn ($r) => ['label' => $r->transfer_no, 'url' => route('stock.transfers.show', $r)],
        ];

        $movements->loadMorph('reference', array_map(fn () => [], $refs));

        $movements->each(function (StockMovement $movement) use ($refs) {
            $movement->reference_label = null;
            $movement->reference_url = null;

            if ($movement->reference && isset($refs[$movement->reference_type])) {
                $resolved = $refs[$movement->reference_type]($movement->reference);
                $movement->reference_label = $resolved['label'];
                $movement->reference_url = $resolved['url'];
            }
        });
    }

    public function destroy(Product $product)
    {
        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
        }

        foreach ($product->images as $image) {
            Storage::disk('public')->delete($image->image_path);
        }

        $product->delete();

        return redirect()->route('products.index', ['type' => $product->type])->with('success', "\"{$product->name}\" deleted.");
    }

    protected function formOptions(): array
    {
        return [
            'categories' => Category::orderBy('name')->get(),
            'brands' => Brand::orderBy('name')->get(),
            'units' => Unit::orderBy('name')->get(),
            'attributes' => Attribute::with('values')->orderBy('name')->get(),
            'stockSites' => Site::where('status', true)->orderBy('name')->get(),
            'stockSiteId' => $this->dutySiteId(request(), 'stock_site_id'),
        ];
    }

    /**
     * Stock quantity typed on the product form: the Site it's counted at,
     * the product's own quantity (simple products) and, per variant row,
     * the quantity plus the balance the form was showing when it loaded.
     */
    protected function validatedStock(Request $request): array
    {
        return $request->validate([
            'stock_site_id' => ['nullable', 'required_with:stock_quantity', 'integer', Rule::exists('sites', 'id')->where('status', true)],
            'stock_quantity' => ['nullable', 'numeric', 'min:0'],
            'stock_original' => ['nullable', 'numeric'],
            'variants.*.stock_quantity' => ['nullable', 'numeric', 'min:0'],
            'variants.*.stock_original' => ['nullable', 'numeric'],
        ]);
    }

    /**
     * On-hand quantity of a product and each of its variants at every Site:
     * [siteId => ['product' => qty, 'variants' => [variantId => qty]]].
     */
    protected function stockBalances(Product $product): array
    {
        $rows = StockMovement::where('product_id', $product->id)
            ->selectRaw("site_id, product_variant_id, SUM(CASE WHEN direction = 'in' THEN quantity ELSE -quantity END) as balance")
            ->groupBy('site_id', 'product_variant_id')
            ->get();

        $balances = [];
        foreach ($rows as $row) {
            $qty = round((float) $row->balance, 4);
            if ($row->product_variant_id) {
                $balances[$row->site_id]['variants'][$row->product_variant_id] = $qty;
            } else {
                $balances[$row->site_id]['product'] = $qty;
            }
        }

        return $balances;
    }

    /**
     * Brings stock at the chosen Site to the quantities typed on the form.
     * The stock ledger is never edited: the first stock an item gets at a
     * Site is posted as initial_stock, and any later change as an
     * adjustment_in/adjustment_out for the difference (reason: recount).
     * A row whose quantity still matches what the form showed is left
     * alone, so sales made while the form was open aren't undone.
     *
     * $rowVariants maps each validated variant row index to its saved variant.
     */
    protected function applyStock(Product $product, array $stock, array $variantRows, array $rowVariants): void
    {
        // Garment stock is entered per lot (Opening Quantity), never here.
        $siteId = $stock['stock_site_id'] ?? null;
        if (! $siteId || $product->type === 'finished_good') {
            return;
        }

        $entries = [];
        if ($product->has_variants) {
            foreach ($variantRows as $i => $row) {
                $input = $stock['variants'][$i] ?? [];
                if (isset($rowVariants[$i])) {
                    $entries[] = [$rowVariants[$i], $input['stock_quantity'] ?? null, $input['stock_original'] ?? null];
                }
            }
        } else {
            $entries[] = [null, $stock['stock_quantity'] ?? null, $stock['stock_original'] ?? null];
        }

        foreach ($entries as [$variant, $quantity, $original]) {
            if ($quantity === null || $quantity === '') {
                continue;
            }
            $quantity = (float) $quantity;
            if ($original !== null && $original !== '' && abs($quantity - (float) $original) < 0.00005) {
                continue;
            }

            $current = StockMovement::balanceFor($product->id, $variant?->id, $siteId);
            $difference = round($quantity - $current, 4);
            if (abs($difference) < 0.00005) {
                continue;
            }

            $hasHistory = StockMovement::where('site_id', $siteId)
                ->where('product_id', $product->id)
                ->where('product_variant_id', $variant?->id)
                ->exists();

            $type = $difference < 0 ? 'adjustment_out' : ($hasHistory ? 'adjustment_in' : 'initial_stock');
            $cost = (float) ($variant?->estimated_cost ?: $product->estimated_cost);

            StockMovement::create([
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'site_id' => $siteId,
                'type' => $type,
                'reason' => $type === 'initial_stock' ? null : 'physical_count',
                'quantity' => abs($difference),
                // Stock added here is valued at the current cost, so it never
                // moves the item's average cost; deductions carry no cost.
                'unit_cost' => $difference > 0 ? $cost : null,
                'note' => $type === 'initial_stock' ? null : 'Stock set from the product form',
                'moved_at' => now()->toDateString(),
                'created_by' => Auth::id(),
            ]);
        }
    }

    protected function validated(Request $request, ?Product $product = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(Product::TYPES))],
            'material_kind' => ['nullable', 'required_if:type,raw_material', Rule::in(array_keys(Product::MATERIAL_KINDS))],
            // Auto-generated from the name when left out (see Product::nextSku()).
            'sku' => ['nullable', 'string', 'max:100', Rule::unique('products', 'sku')->ignore($product?->id)],
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique('products', 'barcode')->ignore($product?->id)],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'stock_unit_id' => ['required', 'integer', 'exists:units,id'],
            'purchase_unit_id' => ['nullable', 'integer', 'exists:units,id'],
            // Purchase/Sale units aren't on the form any more (everything is
            // bought, made and sold in its Stock Unit) — default to 1:1.
            'purchase_unit_conversion' => ['nullable', 'numeric', 'min:0.0001'],
            'sale_unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'sale_unit_conversion' => ['nullable', 'numeric', 'min:0.0001'],
            // Trix's HTML output carries markup overhead beyond the visible
            // text, so this needs far more headroom than a plain textarea.
            // Only ever posted when the form's e-commerce section is shown.
            'description' => ['nullable', 'string', 'max:20000'],
            // Shown on the product page regardless of ecommerce_enabled —
            // see the short_description migration for why it's separate.
            'short_description' => ['nullable', 'string', 'max:500'],
            // Garments keep cost and price on their lots — not on this form.
            'estimated_cost' => ['required_unless:type,finished_good', 'nullable', 'numeric', 'min:0'],
            'selling_price' => ['nullable', 'numeric', 'min:0'],
            'reorder_level' => ['required', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'max:20480'],
            'remove_image' => ['nullable', 'boolean'],
            'gallery_images' => ['nullable', 'array'],
            'gallery_images.*' => ['image', 'max:20480'],
            'remove_gallery_ids' => ['nullable', 'array'],
            'remove_gallery_ids.*' => ['integer', 'exists:product_images,id'],
            'has_variants' => ['nullable', 'boolean'],
            'track_batch' => ['nullable', 'boolean'],
            'track_expiry' => ['nullable', 'boolean'],
            'track_serial' => ['nullable', 'boolean'],
            'warranty_period' => ['nullable', 'integer', 'min:1'],
            'warranty_unit' => ['nullable', 'required_with:warranty_period', 'in:days,months,years'],
            'guarantee_period' => ['nullable', 'integer', 'min:1'],
            'guarantee_unit' => ['nullable', 'required_with:guarantee_period', 'in:days,months,years'],
        ], [
            'material_kind.required_if' => 'Choose whether this is a Fabric or an Accessory.',
        ]);

        // Only raw materials are Fabric / Accessory.
        $validated['material_kind'] = $validated['type'] === 'raw_material' ? $validated['material_kind'] : null;

        // A garment's cost and price live on its lots and its barcode is
        // the lot's; whatever such fields arrive are not the product's.
        if ($validated['type'] === 'finished_good') {
            unset($validated['estimated_cost'], $validated['barcode']);
            $validated['selling_price'] = $product?->selling_price ?? 0;
        } else {
            $validated['selling_price'] ??= 0;
        }

        $validated['purchase_unit_conversion'] ??= 1;
        $validated['sale_unit_conversion'] ??= 1;

        // Normalize booleans (unchecked checkboxes are absent from the request).
        foreach (['has_variants', 'track_batch', 'track_expiry', 'track_serial'] as $flag) {
            $validated[$flag] = $request->boolean($flag);
        }

        // Expiry lives on a batch — enabling it implies batch tracking.
        if ($validated['track_expiry']) {
            $validated['track_batch'] = true;
        }

        // A duration with no period is meaningless — null the unit.
        if (empty($validated['warranty_period'])) {
            $validated['warranty_period'] = null;
            $validated['warranty_unit'] = null;
        }
        if (empty($validated['guarantee_period'])) {
            $validated['guarantee_period'] = null;
            $validated['guarantee_unit'] = null;
        }

        return $validated;
    }

    /**
     * Validate the nested variants payload. Only called when has_variants is on.
     * Uniqueness for sku/barcode is enforced against product_variants, ignoring
     * rows belonging to this product (so its own variants don't self-collide).
     */
    protected function validateVariants(Request $request, ?Product $product): array
    {
        $ignoreIds = $product ? $product->variants()->pluck('id')->all() : [];

        $validated = $request->validate([
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.id' => ['nullable', 'integer'],
            // Blank = auto (parent SKU + variant label) — see syncVariants().
            'variants.*.sku' => ['nullable', 'string', 'max:100', 'distinct',
                function ($attr, $value, $fail) use ($ignoreIds) {
                    if ($value === null || $value === '') {
                        return;
                    }
                    $exists = ProductVariant::where('sku', $value)->whereNotIn('id', $ignoreIds)->exists();
                    if ($exists) {
                        $fail('This SKU is already in use.');
                    }
                }],
            'variants.*.barcode' => ['nullable', 'string', 'max:100', 'distinct',
                function ($attr, $value, $fail) use ($ignoreIds) {
                    if ($value === null || $value === '') {
                        return;
                    }
                    $exists = ProductVariant::where('barcode', $value)->whereNotIn('id', $ignoreIds)->exists();
                    if ($exists) {
                        $fail('This barcode is already in use.');
                    }
                }],
            // Blank = the product's own selling price.
            'variants.*.selling_price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.estimated_cost' => ['nullable', 'numeric', 'min:0'],
            'variants.*.status' => ['nullable', 'boolean'],
            'variants.*.values' => ['required', 'array', 'min:1'],
            'variants.*.values.*' => ['required', 'integer', 'exists:attribute_values,id'],
        ]);

        return $validated['variants'];
    }

    /**
     * Create/update/delete variants for a product and re-sync their
     * attribute-value pivot rows. $variants is the validated variant array.
     * Returns the saved variant for each row, keyed by the row's index.
     */
    protected function syncVariants(Product $product, array $variants): array
    {
        $keepIds = [];
        $rowVariants = [];

        foreach ($variants as $index => $row) {
            $attributes = [
                'sku' => filled($row['sku'] ?? null) ? $row['sku'] : null,
                'barcode' => $row['barcode'] ?? null,
                'selling_price' => filled($row['selling_price'] ?? null) ? $row['selling_price'] : $product->selling_price,
                'estimated_cost' => $row['estimated_cost'] ?? null,
                'status' => (bool) ($row['status'] ?? true),
            ];

            if (! empty($row['id'])) {
                $variant = $product->variants()->findOrFail($row['id']);

                // Same rule as the parent Product: once a variant has stock
                // movement history, its cost is auto-maintained and this
                // (readonly) form field must not overwrite it.
                if ($variant->stockMovements()->exists()) {
                    unset($attributes['estimated_cost']);
                }

                // Blank SKU on an existing variant keeps whatever it already has.
                if ($attributes['sku'] === null) {
                    unset($attributes['sku']);
                }

                $variant->update($attributes);
            } else {
                $variant = $product->variants()->create(['sku' => $attributes['sku'] ?? 'PENDING-'.Str::uuid()] + $attributes);
            }

            $keepIds[] = $variant->id;
            $rowVariants[$index] = $variant;

            // Rebuild the attribute-value links: values is [attribute_id => attribute_value_id].
            $variant->attributeValues()->detach();
            foreach ($row['values'] as $attributeId => $valueId) {
                $variant->attributeValues()->attach($valueId, ['attribute_id' => (int) $attributeId]);
            }

            if (blank($row['sku'] ?? null) && (empty($row['id']) || str_starts_with($variant->sku, 'PENDING-'))) {
                $variant->update(['sku' => $this->variantSku($product, $variant->load('attributeValues'))]);
            }

            if (blank($variant->barcode)) {
                $variant->update(['barcode' => Product::internalBarcode('21', $variant->id)]);
            }
        }

        // Remove variants no longer present — except a size that already has
        // lots (bundles, stock, sales point at it): that one is switched off.
        $product->variants()->whereNotIn('id', $keepIds)->each(function (ProductVariant $variant) {
            if (Lot::where('product_variant_id', $variant->id)->exists()) {
                $variant->update(['status' => false]);

                return;
            }
            $variant->attributeValues()->detach();
            $variant->delete();
        });

        return $rowVariants;
    }

    /**
     * Auto SKU for a variant: parent SKU + its attribute values, e.g.
     * FG-00003-M or FG-00003-RED-M, suffixed -2, -3… if already taken.
     */
    protected function variantSku(Product $product, ProductVariant $variant): string
    {
        $suffix = $variant->attributeValues->pluck('value')->map(fn ($v) => Str::upper(Str::slug($v)))->implode('-');
        $base = $suffix !== '' ? "{$product->sku}-{$suffix}" : "{$product->sku}-{$variant->id}";

        $sku = $base;
        for ($n = 2; ProductVariant::where('sku', $sku)->where('id', '!=', $variant->id)->exists(); $n++) {
            $sku = "{$base}-{$n}";
        }

        return $sku;
    }

    /**
     * Delete gallery photos the form marked for removal, then append any
     * newly uploaded ones after the current highest sort_order. Only ever
     * populated when the form's e-commerce section is shown.
     */
    protected function syncGalleryImages(Product $product, array $validated): void
    {
        foreach ($validated['remove_gallery_ids'] ?? [] as $imageId) {
            $image = $product->images()->find($imageId);

            if ($image) {
                Storage::disk('public')->delete($image->image_path);
                $image->delete();
            }
        }

        if (! empty($validated['gallery_images'])) {
            $nextOrder = (int) $product->images()->max('sort_order') + 1;

            foreach ($validated['gallery_images'] as $file) {
                $product->images()->create([
                    'image_path' => CompressedImage::store($file, 'products'),
                    'sort_order' => $nextOrder++,
                ]);
            }
        }
    }
}
