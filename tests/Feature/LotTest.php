<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Site;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LotTest extends TestCase
{
    use RefreshDatabase;

    private Product $panjabi;

    private Unit $pcs;

    private Category $category;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->user = User::factory()->create());
        $this->category = Category::create(['name' => 'Garments']);
        $this->pcs = Unit::create(['name' => 'Piece', 'short_name' => 'Pcs']);
        $this->panjabi = $this->garment('Panjabi', 'P-001');
    }

    private function garment(string $name, string $sku): Product
    {
        return Product::create([
            'name' => $name, 'type' => 'finished_good', 'sku' => $sku, 'category_id' => $this->category->id,
            'stock_unit_id' => $this->pcs->id, 'estimated_cost' => 0, 'selling_price' => 0, 'status' => true, 'has_variants' => true,
        ]);
    }

    private function sizeVariant(Product $product, string $label)
    {
        $size = Attribute::firstOrCreate(['name' => 'Size']);
        $value = $size->values()->firstOrCreate(['value' => $label]);
        $variant = $product->variants()->create(['sku' => "{$product->sku}-{$label}", 'selling_price' => 0, 'status' => true]);
        $variant->attributeValues()->attach($value->id, ['attribute_id' => $size->id]);

        return $variant->fresh();
    }

    private function lot(Product $product, string $baseNo, $variant = null): Lot
    {
        return Lot::create([
            'lot_no' => Lot::numberFor($baseNo, $variant), 'base_no' => $baseNo, 'product_id' => $product->id,
            'product_variant_id' => $variant?->id, 'source' => 'production', 'unit_cost' => 400,
        ]);
    }

    public function test_next_base_no_counts_per_product(): void
    {
        $this->assertSame('P-001-01', Lot::nextBaseNo($this->panjabi));
        $this->lot($this->panjabi, 'P-001-01');
        $this->lot($this->panjabi, 'P-001-01', $this->sizeVariant($this->panjabi, '16'));
        $this->assertSame('P-001-02', Lot::nextBaseNo($this->panjabi));

        $frock = $this->garment('Frock', 'F-001');
        $this->assertSame('F-001-01', Lot::nextBaseNo($frock));
    }

    public function test_next_base_no_grows_past_99(): void
    {
        $this->lot($this->panjabi, 'P-001-99');
        $this->assertSame('P-001-100', Lot::nextBaseNo($this->panjabi));
    }

    public function test_number_for_appends_size(): void
    {
        $this->assertSame('P-001-01-16-18-20', Lot::numberFor('P-001-01', $this->sizeVariant($this->panjabi, '16-18-20')));
        $this->assertSame('P-001-01-STD', Lot::numberFor('P-001-01', null));
    }

    public function test_balance_at_sums_lot_movements_per_site(): void
    {
        $a = Site::create(['name' => 'Factory', 'code' => 'FAC', 'type' => 'Factory', 'status' => true]);
        $b = Site::create(['name' => 'Outlet', 'code' => 'OUT', 'type' => 'Outlet', 'status' => true]);
        $variant = $this->sizeVariant($this->panjabi, '16');
        $lot = $this->lot($this->panjabi, 'P-001-01', $variant);
        $other = $this->lot($this->panjabi, 'P-001-02', $variant);

        $move = fn ($lot, $site, $type, $qty) => StockMovement::create([
            'product_id' => $this->panjabi->id, 'product_variant_id' => $variant->id, 'lot_id' => $lot->id,
            'site_id' => $site->id, 'type' => $type, 'quantity' => $qty, 'unit_cost' => 400, 'moved_at' => '2026-12-24', 'created_by' => $this->user->id,
        ]);
        $move($lot, $a, 'production', 50);
        $move($lot, $a, 'sale', 12);
        $move($lot, $b, 'transfer_in', 5);
        $move($other, $a, 'production', 30);

        $this->assertEquals(38, $lot->balanceAt($a->id));
        $this->assertEquals(5, $lot->balanceAt($b->id));
        $this->assertEquals([$lot->id => 38.0, $other->id => 30.0], Lot::balancesAt($a->id, [$lot->id, $other->id])->all());
    }

    public function test_garment_movement_without_lot_is_refused(): void
    {
        $site = Site::create(['name' => 'Factory', 'code' => 'FAC', 'type' => 'Factory', 'status' => true]);

        $this->expectException(\InvalidArgumentException::class);
        StockMovement::create([
            'product_id' => $this->panjabi->id, 'site_id' => $site->id, 'type' => 'production',
            'quantity' => 1, 'moved_at' => '2026-12-24', 'created_by' => $this->user->id,
        ]);
    }

    public function test_fabric_movement_without_lot_is_allowed(): void
    {
        $site = Site::create(['name' => 'Factory', 'code' => 'FAC', 'type' => 'Factory', 'status' => true]);
        $silk = Product::create([
            'name' => 'Silk', 'type' => 'raw_material', 'material_kind' => 'fabric', 'sku' => 'SLK', 'category_id' => $this->category->id,
            'stock_unit_id' => $this->pcs->id, 'estimated_cost' => 0, 'selling_price' => 0, 'status' => true,
        ]);

        StockMovement::create([
            'product_id' => $silk->id, 'site_id' => $site->id, 'type' => 'purchase', 'quantity' => 10, 'unit_cost' => 5, 'moved_at' => '2026-12-24', 'created_by' => $this->user->id,
        ]);
        $this->assertEquals(10, StockMovement::balanceFor($silk->id, null, $site->id));
    }
}
