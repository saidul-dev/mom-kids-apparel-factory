<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;

/**
 * A production lot for one finished garment (product or variant) at one
 * Site. Pieces flow Cutting → Sewing → Finishing (iron) → Blister/Poly;
 * each stage can only take what the previous stage has handed over and
 * not yet passed on, e.g. 500 cut → 300 sewn → 200 ironed → 150 packed
 * leaves 200 at cutting, 100 at sewing and 50 at finishing. Only
 * Blister/Poly puts goods into finished stock.
 * See docs/garments-production.md.
 */
class ProductionOrder extends Model
{
    public const STATUSES = ['in_progress', 'completed'];

    /**
     * Fixed stage order — each stage draws from the one before it.
     */
    public const STAGES = [
        'cutting' => 'Cutting',
        'sewing' => 'Sewing',
        'finishing' => 'Finishing (Iron)',
        'packing' => 'Blister / Poly',
    ];

    /** The costing line each piece-rate stage's labour goes on. */
    public const PIECE_RATE_COST_LINES = [
        'sewing' => 'Sewing (Silai)',
        'finishing' => 'Finishing / Iron',
        'packing' => 'Poly / Packing',
    ];

    /**
     * The stage whose output goes into finished-goods stock.
     */
    public const FINAL_STAGE = 'packing';

    protected $fillable = [
        'production_no',
        'cutting_id',
        'site_id',
        'product_id',
        'product_variant_id',
        'planned_quantity',
        'start_date',
        'status',
        'note',
        'design_image_path',
        'created_by',
        'completed_at',
        'completed_by',
        'wastage_value',
    ];

    protected $casts = [
        'planned_quantity' => 'decimal:4',
        'start_date' => 'date',
        'completed_at' => 'date',
        'wastage_value' => 'decimal:2',
    ];

    /** The lot its finished pieces go into (same number as the order). */
    public function lot(): HasOne
    {
        return $this->hasOne(Lot::class);
    }

    public function cutting(): BelongsTo
    {
        return $this->belongsTo(Cutting::class);
    }

    public function costLines(): HasMany
    {
        return $this->hasMany(ProductionCostLine::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Hand-written cost of one piece of this size (sum of its costing
     * lines), or null when no costing has been entered.
     */
    public function costPerPiece(): ?float
    {
        $lines = $this->relationLoaded('costLines') ? $this->costLines : $this->costLines()->get();

        return $lines->isEmpty() ? null : round((float) $lines->sum('amount'), 2);
    }

    /**
     * Costing can change until the lot's first pieces reach Blister/Poly —
     * from then on finished stock has been valued at it.
     */
    public function costingLocked(): bool
    {
        return ! $this->isOpen()
            || $this->stageEntries()->where('stage', self::FINAL_STAGE)->exists();
    }

    public function getDesignImageUrlAttribute(): ?string
    {
        return $this->design_image_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->design_image_path) : null;
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function stageEntries(): HasMany
    {
        return $this->hasMany(ProductionStageEntry::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(ProductionMaterial::class);
    }

    public function outsideWorks(): HasMany
    {
        return $this->hasMany(ProductionOutsideWork::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'reference');
    }

    public function ledgerTransactions(): MorphMany
    {
        return $this->morphMany(LedgerTransaction::class, 'reference');
    }

    public function getItemLabelAttribute(): string
    {
        return $this->productVariant
            ? "{$this->product->name} — {$this->productVariant->label}"
            : $this->product->name;
    }

    /**
     * Total pieces recorded per stage, e.g. ['cutting' => 200, 'sewing' => 100, 'finishing' => 50].
     */
    public function stageTotals(): array
    {
        $sums = $this->stageEntries()
            ->selectRaw('stage, SUM(quantity) as total')
            ->groupBy('stage')
            ->pluck('total', 'stage');

        return collect(self::STAGES)->map(fn ($label, $stage) => (float) ($sums[$stage] ?? 0))->all();
    }

    /**
     * Pieces a stage can still take: whatever the previous stage has
     * produced that this stage hasn't processed yet. Cutting has no
     * upstream stage, so it's unbounded (null).
     */
    public function availableFor(string $stage, ?array $totals = null): ?float
    {
        $totals ??= $this->stageTotals();
        $stages = array_keys(self::STAGES);
        $index = array_search($stage, $stages, true);

        if ($index === false || $index === 0) {
            return null;
        }

        return max($totals[$stages[$index - 1]] - $totals[$stage], 0);
    }

    /**
     * Pieces cut but not yet packed into finished stock — everything still
     * on the floor.
     */
    public function piecesInProcess(?array $totals = null): float
    {
        $totals ??= $this->stageTotals();

        return max($totals['cutting'] - $totals[self::FINAL_STAGE], 0);
    }

    /**
     * Where the pieces are right now: done at a stage but not yet taken by
     * the next one. 'stock' is what has been packed into finished goods.
     */
    public function currentlyAt(?array $totals = null): array
    {
        $totals ??= $this->stageTotals();
        $stages = array_keys(self::STAGES);
        $current = [];

        foreach ($stages as $i => $stage) {
            $next = $stages[$i + 1] ?? null;
            $current[$stage] = $next ? max($totals[$stage] - $totals[$next], 0) : 0;
        }
        $current['stock'] = $totals[self::FINAL_STAGE];
        unset($current[self::FINAL_STAGE]);

        // A completed lot has nothing left on the floor — whatever wasn't
        // packed was written off as wastage when it was closed.
        if ($this->exists && ! $this->isOpen()) {
            $current = array_map(fn () => 0, $current);
            $current['stock'] = $totals[self::FINAL_STAGE];
        }

        return $current;
    }

    /**
     * Cost sitting in Work-in-Progress for this lot: every material issued
     * to it plus outside work (embroidery, print...), less what
     * Blister/Poly has already moved into finished stock and whatever was
     * written off on close.
     */
    public function wipValue(): float
    {
        return max($this->wipBalance(), 0);
    }

    /**
     * WIP for this lot without the floor at zero: a Cutting lot is stocked
     * at its costing, which can be more than the material issued to it.
     */
    public function wipBalance(): float
    {
        $issued = (float) $this->materials()->selectRaw('COALESCE(SUM(quantity * unit_cost), 0) as v')->value('v')
            + (float) $this->outsideWorks()->sum('amount');
        $finished = (float) $this->stageEntries()->where('stage', self::FINAL_STAGE)
            ->selectRaw('COALESCE(SUM(quantity * unit_cost), 0) as v')->value('v');

        return round($issued - $finished - (float) $this->wastage_value, 2);
    }

    /**
     * Floor-wide picture across every running production at a Site (or
     * all Sites): lots running, pieces sitting at each stage right now, and
     * pieces finished today / this month. Pieces only — no money — so any
     * production screen or dashboard can show it.
     *
     * @return array{running: int, floor: array<string, float>, packedToday: float, packedMonth: float}
     */
    public static function floorSummary(?int $siteId = null): array
    {
        // Each lot's stage totals only ever shrink stage to stage, so summing
        // them before subtracting gives the same answer as per-lot math.
        $open = DB::table('production_stage_entries')
            ->join('production_orders', 'production_orders.id', '=', 'production_stage_entries.production_order_id')
            ->where('production_orders.status', 'in_progress')
            ->when($siteId, fn ($q) => $q->where('production_orders.site_id', $siteId))
            ->selectRaw('stage, SUM(quantity) as total')
            ->groupBy('stage')
            ->pluck('total', 'stage');
        $openTotals = collect(self::STAGES)->map(fn ($l, $stage) => (float) ($open[$stage] ?? 0))->all();

        $packed = fn () => DB::table('production_stage_entries')
            ->join('production_orders', 'production_orders.id', '=', 'production_stage_entries.production_order_id')
            ->where('stage', self::FINAL_STAGE)
            ->when($siteId, fn ($q) => $q->where('production_orders.site_id', $siteId));

        return [
            'running' => self::where('status', 'in_progress')->when($siteId, fn ($q) => $q->where('site_id', $siteId))->count(),
            'floor' => (new self)->currentlyAt($openTotals),
            'packedToday' => (float) $packed()->whereDate('entry_date', today())->sum('quantity'),
            'packedMonth' => (float) $packed()->whereDate('entry_date', '>=', now()->startOfMonth())->whereDate('entry_date', '<=', today())->sum('quantity'),
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === 'in_progress';
    }

    /**
     * This size's piece rates as costing lines ([name => rate]), so the
     * costing starts with the labour already priced (HRM → Piece Rates).
     */
    public function pieceRateCostLines(): array
    {
        $lines = [];
        foreach (self::PIECE_RATE_COST_LINES as $stage => $name) {
            $rate = PieceRate::rateFor($this->product_id, $this->product_variant_id, $stage);
            if ($rate !== null) {
                $lines[$name] = $rate;
            }
        }

        return $lines;
    }
}
