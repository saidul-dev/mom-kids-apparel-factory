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

    public function test_garment_opening_quantity_makes_a_lot_per_size_with_cost_and_price(): void
    {
        $this->garment([
            ['variant_id' => $this->variant('1-2')->id, 'quantity' => 40, 'unit_cost' => 300, 'price' => 450],
            ['variant_id' => $this->variant('3-4')->id, 'quantity' => '', 'unit_cost' => 300],
        ], ['lot_no' => 'OLD-7'])->assertSessionHasNoErrors()->assertRedirect();

        $lot = Lot::sole();
        $this->assertSame('OLD-7-1-2', $lot->lot_no);
        $this->assertSame('OLD-7', $lot->base_no);
        $this->assertSame('opening', $lot->source);
        $this->assertEquals(300, $lot->unit_cost);
        $this->assertEquals(450, $lot->price);

        $movement = StockMovement::sole();
        $this->assertSame('initial_stock', $movement->type);
        $this->assertSame($lot->id, $movement->lot_id);
        $this->assertEquals(40, $lot->balanceAt($this->factory->id));

        $this->get(route('stock.initial.index', ['site_id' => $this->factory->id]))
            ->assertOk()->assertSee('Opening Quantity')->assertSee('OLD-7-1-2');
    }

    public function test_blank_lot_no_gets_the_next_number_of_the_item(): void
    {
        $this->garment([['variant_id' => $this->variant('1-2')->id, 'quantity' => 5, 'unit_cost' => 300]])->assertSessionHasNoErrors();
        $this->garment([['variant_id' => $this->variant('3-4')->id, 'quantity' => 5, 'unit_cost' => 300]])->assertSessionHasNoErrors();

        $this->assertSame(['FRK-01-1-2', 'FRK-02-3-4'], Lot::orderBy('id')->pluck('lot_no')->all());
    }

    public function test_the_same_lot_no_and_size_adds_to_that_lot_at_its_cost(): void
    {
        $this->garment([['variant_id' => $this->variant('1-2')->id, 'quantity' => 40, 'unit_cost' => 300]], ['lot_no' => 'OLD-7']);
        $this->garment([['variant_id' => $this->variant('1-2')->id, 'quantity' => 10, 'unit_cost' => 999]], ['lot_no' => 'OLD-7'])
            ->assertSessionHasNoErrors();

        $lot = Lot::sole();
        $this->assertEquals(50, $lot->balanceAt($this->factory->id));
        $this->assertEquals(300, $lot->fresh()->unit_cost);
        $this->assertEquals([300.0, 300.0], StockMovement::pluck('unit_cost')->map(fn ($c) => (float) $c)->all());
    }

    public function test_a_lot_no_of_another_item_is_refused(): void
    {
        $shirt = Product::create([
            'name' => 'Shirt', 'type' => 'finished_good', 'sku' => 'SHT', 'category_id' => $this->frock->category_id,
            'stock_unit_id' => $this->frock->stock_unit_id, 'estimated_cost' => 0, 'selling_price' => 0, 'status' => true,
        ]);
        $this->garment([['variant_id' => $this->variant('1-2')->id, 'quantity' => 40, 'unit_cost' => 300]], ['lot_no' => 'OLD-7']);

        $this->post(route('stock.initial.store'), [
            'site_id' => $this->factory->id, 'moved_at' => '2026-12-01', 'kind' => 'garment', 'lot_no' => 'OLD-7',
            'product_id' => $shirt->id, 'sizes' => [['variant_id' => null, 'quantity' => 5, 'unit_cost' => 100]],
        ])->assertSessionHasErrors('lot_no');

        $this->assertSame(1, Lot::count());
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

    public function test_a_bare_number_gets_the_item_code_in_front(): void
    {
        $this->garment([['variant_id' => $this->variant('1-2')->id, 'quantity' => 5, 'unit_cost' => 300]], ['lot_no' => '2'])
            ->assertSessionHasNoErrors();
        $this->garment([['variant_id' => $this->variant('3-4')->id, 'quantity' => 5, 'unit_cost' => 300]], ['lot_no' => '07'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['FRK-02-1-2', 'FRK-07-3-4'], Lot::orderBy('id')->pluck('lot_no')->all());
        $this->assertSame('FRK-02', Lot::first()->base_no);
    }

    public function test_the_page_knows_each_sizes_lot_no_before_saving(): void
    {
        $this->garment([['variant_id' => $this->variant('1-2')->id, 'quantity' => 5, 'unit_cost' => 300]])->assertSessionHasNoErrors();

        // What the rows need to show the lot no a size will get: the item's
        // next number, each size's ending and the lots it already has.
        $this->get(route('stock.initial.index', ['site_id' => $this->factory->id]))->assertOk()
            ->assertViewHas('garments', function ($garments) {
                $frock = collect($garments)->firstWhere('sku', 'FRK');

                return $frock['next_base'] === 'FRK-02'
                    && collect($frock['sizes'])->pluck('suffix')->all() === ['1-2', '3-4']
                    && $frock['lots'] === ['FRK-01-1-2'];
            })
            ->assertSee('lotNoFor(row)', false);
    }
}
