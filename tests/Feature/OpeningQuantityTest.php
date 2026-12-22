<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\Site;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpeningQuantityTest extends TestCase
{
    use RefreshDatabase;

    private Site $factory;

    private Product $frock;

    private Product $silk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin);

        $this->factory = Site::create(['name' => 'Factory', 'code' => 'FAC-01', 'type' => 'Factory', 'status' => true]);
        $category = Category::create(['name' => 'Garments']);
        $pcs = Unit::create(['name' => 'Piece', 'short_name' => 'Pcs']);

        $size = Attribute::create(['name' => 'Size']);
        $this->frock = Product::create([
            'name' => 'Baby Frock', 'type' => 'finished_good', 'sku' => 'FRK', 'category_id' => $category->id,
            'stock_unit_id' => $pcs->id, 'estimated_cost' => 0, 'selling_price' => 650, 'status' => true, 'has_variants' => true,
        ]);
        foreach (['1-2', '3-4'] as $i => $label) {
            $value = $size->values()->create(['value' => $label, 'sort_order' => $i]);
            $variant = $this->frock->variants()->create(['sku' => "FRK-{$label}", 'selling_price' => 650, 'status' => true]);
            $variant->attributeValues()->attach($value->id, ['attribute_id' => $size->id]);
        }

        $this->silk = Product::create([
            'name' => 'Silk Fabric', 'type' => 'raw_material', 'material_kind' => 'fabric', 'sku' => 'SLK', 'category_id' => $category->id,
            'stock_unit_id' => $pcs->id, 'estimated_cost' => 0, 'selling_price' => 0, 'status' => true,
        ]);
    }

    private function variant(string $label)
    {
        return $this->frock->variants()->get()->first(fn ($v) => $v->label === $label);
    }

    private function garment(array $sizes, array $extra = [])
    {
        return $this->post(route('stock.initial.store'), $extra + [
            'site_id' => $this->factory->id, 'moved_at' => '2026-12-01', 'kind' => 'garment',
            'product_id' => $this->frock->id, 'sizes' => $sizes,
        ]);
    }

    public function test_garment_opening_quantity_is_entered_size_by_size_with_a_lot_no(): void
    {
        $this->garment([
            ['variant_id' => $this->variant('1-2')->id, 'quantity' => 40, 'unit_cost' => 300],
            ['variant_id' => $this->variant('3-4')->id, 'quantity' => '', 'unit_cost' => 300],
        ], ['lot_no' => 'LOT-OLD-7'])->assertSessionHasNoErrors()->assertRedirect();

        $movement = StockMovement::sole();
        $this->assertSame('initial_stock', $movement->type);
        $this->assertSame($this->variant('1-2')->id, $movement->product_variant_id);
        $this->assertSame('LOT-OLD-7', $movement->batch_no);
        $this->assertEquals(40, StockMovement::balanceFor($this->frock->id, $this->variant('1-2')->id, $this->factory->id));

        // A size that already has stock can be given more opening quantity later.
        $this->garment([['variant_id' => $this->variant('1-2')->id, 'quantity' => 10, 'unit_cost' => 360]])->assertSessionHasNoErrors();
        $this->assertEquals(50, StockMovement::balanceFor($this->frock->id, $this->variant('1-2')->id, $this->factory->id));

        $this->get(route('stock.initial.index', ['site_id' => $this->factory->id]))
            ->assertOk()->assertSee('Opening Quantity')->assertSee('LOT-OLD-7');
    }

    public function test_each_entered_size_needs_a_cost_and_at_least_one_size_is_needed(): void
    {
        $this->garment([['variant_id' => $this->variant('1-2')->id, 'quantity' => 5, 'unit_cost' => '']])
            ->assertSessionHasErrors('sizes.0.unit_cost');
        $this->garment([['variant_id' => $this->variant('1-2')->id, 'quantity' => '', 'unit_cost' => 100]])
            ->assertSessionHasErrors('sizes');
        $this->assertSame(0, StockMovement::count());
    }

    public function test_fabric_and_accessories_get_opening_quantity_too(): void
    {
        $this->post(route('stock.initial.store'), [
            'site_id' => $this->factory->id, 'moved_at' => '2026-12-01', 'kind' => 'material',
            'materials' => [['item' => "product-{$this->silk->id}", 'quantity' => 12.5, 'unit_cost' => 950]],
        ])->assertSessionHasNoErrors();

        $this->assertEquals(12.5, StockMovement::balanceFor($this->silk->id, null, $this->factory->id));

        // A garment can't be slipped in as a material.
        $this->post(route('stock.initial.store'), [
            'site_id' => $this->factory->id, 'moved_at' => '2026-12-01', 'kind' => 'material',
            'materials' => [['item' => 'variant-'.$this->variant('1-2')->id, 'quantity' => 1, 'unit_cost' => 1]],
        ])->assertSessionHasErrors('materials.0.item');
    }
}
