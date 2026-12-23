<?php

namespace Tests\Feature;

use App\Http\Controllers\Concerns\ResolvesStockItems;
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

class LotPickerTest extends TestCase
{
    use RefreshDatabase;

    private Site $factory;

    private Product $panjabi;

    private Lot $lot;

    private object $picker;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->factory = Site::create(['name' => 'Factory', 'code' => 'FAC', 'type' => 'Factory', 'status' => true]);
        $category = Category::create(['name' => 'Garments']);
        $pcs = Unit::create(['name' => 'Piece', 'short_name' => 'Pcs']);
        $this->panjabi = Product::create([
            'name' => 'Panjabi', 'type' => 'finished_good', 'sku' => 'P-001', 'category_id' => $category->id,
            'stock_unit_id' => $pcs->id, 'estimated_cost' => 0, 'selling_price' => 0, 'status' => true, 'has_variants' => true,
        ]);
        $size = Attribute::create(['name' => 'Size']);
        $value = $size->values()->create(['value' => '16']);
        $variant = $this->panjabi->variants()->create(['sku' => 'P-001-16', 'selling_price' => 0, 'status' => true]);
        $variant->attributeValues()->attach($value->id, ['attribute_id' => $size->id]);

        $this->lot = Lot::create([
            'lot_no' => 'P-001-01-16', 'base_no' => 'P-001-01', 'product_id' => $this->panjabi->id,
            'product_variant_id' => $variant->id, 'source' => 'opening', 'unit_cost' => 400, 'price' => 750,
        ]);
        StockMovement::create([
            'product_id' => $this->panjabi->id, 'product_variant_id' => $variant->id, 'lot_id' => $this->lot->id,
            'site_id' => $this->factory->id, 'type' => 'initial_stock', 'quantity' => 40, 'unit_cost' => 400,
            'moved_at' => '2026-12-24', 'created_by' => $user->id,
        ]);
        Lot::create([
            'lot_no' => 'P-001-02-16', 'base_no' => 'P-001-02', 'product_id' => $this->panjabi->id,
            'product_variant_id' => $variant->id, 'source' => 'production',
        ]);

        $this->picker = new class
        {
            use ResolvesStockItems;

            public function options(int $siteId, bool $inStockOnly = false)
            {
                return $this->lotOptions($siteId, $inStockOnly);
            }

            public function resolve(string $item)
            {
                return $this->resolveItem($item);
            }
        };
    }

    public function test_garment_lots_are_offered_with_their_stock_cost_and_price(): void
    {
        $options = $this->picker->options($this->factory->id);

        $this->assertCount(2, $options);
        $first = $options->firstWhere('id', "lot-{$this->lot->id}");
        $this->assertSame('P-001-01-16', $first['lot_no']);
        $this->assertSame('P-001-01-16 · Panjabi · 16', $first['name']);
        $this->assertEquals(40, $first['balance']);
        $this->assertEquals(400, $first['cost']);
        $this->assertEquals(750, $first['price']);
    }

    public function test_in_stock_only_drops_empty_lots(): void
    {
        $this->assertSame(["lot-{$this->lot->id}"], $this->picker->options($this->factory->id, true)->pluck('id')->all());
    }

    public function test_lots_of_an_inactive_item_are_not_offered(): void
    {
        $this->panjabi->update(['status' => false]);

        $this->assertCount(0, $this->picker->options($this->factory->id));
    }

    public function test_a_lot_resolves_to_its_item_size_and_lot(): void
    {
        [$product, $variant, $lot] = $this->picker->resolve("lot-{$this->lot->id}");

        $this->assertSame($this->panjabi->id, $product->id);
        $this->assertSame($this->lot->product_variant_id, $variant->id);
        $this->assertSame($this->lot->id, $lot->id);
        $this->assertSame([null, null, null], $this->picker->resolve('lot-999'));
    }
}
