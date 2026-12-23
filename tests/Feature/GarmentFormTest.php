<?php

namespace Tests\Feature;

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

class GarmentFormTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);
        Site::create(['name' => 'Factory', 'code' => 'FAC-01', 'type' => 'Factory', 'status' => true]);
        Unit::create(['name' => 'Piece', 'short_name' => 'Pcs']);
    }

    public function test_the_garment_form_has_no_price_barcode_or_opening_stock(): void
    {
        $html = $this->get(route('products.create', ['type' => 'finished_good']))->assertOk()->getContent();

        foreach (['name="selling_price"', 'name="estimated_cost"', 'name="barcode"', 'name="stock_quantity"', "][sku]", "][barcode]", "][selling_price]", "][estimated_cost]", "][stock_quantity]"] as $field) {
            $this->assertStringNotContainsString($field, $html, "Garment form still has {$field}");
        }
    }

    public function test_the_fabric_form_keeps_its_cost_and_opening_stock(): void
    {
        $this->get(route('products.create', ['type' => 'raw_material']))->assertOk()
            ->assertSee('name="estimated_cost"', false)
            ->assertSee('name="stock_quantity"', false);
    }

    public function test_a_garment_saves_without_any_price(): void
    {
        $this->post(route('products.store'), [
            'name' => 'Panjabi', 'type' => 'finished_good',
            'category_id' => Category::create(['name' => 'Kids'])->id,
            'stock_unit_id' => Unit::first()->id, 'reorder_level' => 0,
        ])->assertSessionHasNoErrors()->assertRedirect(route('products.index', ['type' => 'finished_good']));

        $panjabi = Product::where('name', 'Panjabi')->sole();
        $this->assertEquals(0, $panjabi->selling_price);
        $this->assertSame('P-001', $panjabi->sku);
    }

    public function test_the_website_shows_the_price_of_the_newest_lot_in_stock(): void
    {
        $category = Category::create(['name' => 'Kids']);
        $panjabi = Product::create([
            'name' => 'Panjabi', 'type' => 'finished_good', 'sku' => 'P-001', 'category_id' => $category->id,
            'stock_unit_id' => Unit::first()->id, 'estimated_cost' => 0, 'selling_price' => 0, 'status' => true,
        ]);
        $site = Site::first();
        foreach ([['P-001-01', 650], ['P-001-02', 720], ['P-001-03', 999]] as $i => [$base, $price]) {
            $lot = Lot::create(['lot_no' => "{$base}-STD", 'base_no' => $base, 'product_id' => $panjabi->id, 'source' => 'opening', 'unit_cost' => 400, 'price' => $price]);
            if ($i < 2) { // the third lot has no stock
                StockMovement::create([
                    'product_id' => $panjabi->id, 'lot_id' => $lot->id, 'site_id' => $site->id, 'type' => 'initial_stock',
                    'quantity' => 5, 'unit_cost' => 400, 'moved_at' => '2026-12-24', 'created_by' => $this->admin->id,
                ]);
            }
        }

        $this->assertEquals(720, $panjabi->fresh()->displayPrice());
    }

    public function test_the_garment_list_shows_stock_and_lot_price_not_cost(): void
    {
        $panjabi = Product::create([
            'name' => 'Panjabi', 'type' => 'finished_good', 'sku' => 'P-001', 'category_id' => Category::create(['name' => 'Kids'])->id,
            'stock_unit_id' => Unit::first()->id, 'estimated_cost' => 0, 'selling_price' => 0, 'status' => true,
        ]);
        $lot = Lot::create(['lot_no' => 'P-001-01-STD', 'base_no' => 'P-001-01', 'product_id' => $panjabi->id, 'source' => 'opening', 'unit_cost' => 400, 'price' => 650]);
        StockMovement::create([
            'product_id' => $panjabi->id, 'lot_id' => $lot->id, 'site_id' => Site::first()->id, 'type' => 'initial_stock',
            'quantity' => 37, 'unit_cost' => 400, 'moved_at' => '2026-12-24', 'created_by' => $this->admin->id,
        ]);

        $html = $this->get(route('products.index', ['type' => 'finished_good']))->assertOk()
            ->assertSee('650.00')
            ->assertSee('37 pcs')
            ->getContent();

        $this->assertStringNotContainsString('__raw_block', $html);
        $this->assertStringNotContainsString('>Cost<', $html);
    }
}
