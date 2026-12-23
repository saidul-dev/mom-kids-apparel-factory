<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * One cutting of a finished item in several sizes, numbered from the
 * item's code (P-001-01 — see Lot::nextBaseNo()). Each size
 * cut is its own production lot underneath (productionOrders), which then
 * moves through Sewing → Finishing → Blister/Poly on its own.
 * See docs/garments-production.md.
 */
class Cutting extends Model
{
    protected $fillable = [
        'cutting_no',
        'site_id',
        'product_id',
        'cutting_date',
        'note',
        'created_by',
    ];

    protected $casts = [
        'cutting_date' => 'date',
    ];


    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function fabrics(): HasMany
    {
        return $this->hasMany(CuttingFabric::class);
    }

    public function productionOrders(): HasMany
    {
        return $this->hasMany(ProductionOrder::class);
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'reference');
    }
}
