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

class ProductStockQuantityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->site = Site::create(['name' => 'Factory', 'code' => 'FAC-01', 'type' => 'Factory', 'status' => true]);
    }

    private function payload(array $extra = []): array
    {
        return $extra + [
            'name' => 'Cotton Fabric',
            'type' => 'raw_material',
            'material_kind' => 'fabric',
            'category_id' => Category::firstOrCreate(['name' => 'Apparel'])->id,
            'stock_unit_id' => Unit::firstOrCreate(['name' => 'Piece', 'short_name' => 'pc'])->id,
            'estimated_cost' => 50,
            'selling_price' => 90,
            'reorder_level' => 0,
            'stock_site_id' => $this->site->id,
        ];
    }

    public function test_opening_quantity_on_create_posts_initial_stock_at_cost(): void
    {
        $this->actingAs($this->admin)->post(route('products.store'), $this->payload(['stock_quantity' => 25]))
            ->assertRedirect(route('products.index', ['type' => 'raw_material']));

        $product = Product::where('name', 'Cotton Fabric')->firstOrFail();
        $movement = StockMovement::where('product_id', $product->id)->sole();

        $this->assertSame('initial_stock', $movement->type);
        $this->assertEquals(25, $movement->quantity);
        $this->assertEquals(50, $movement->unit_cost);
        $this->assertEquals(25, StockMovement::balanceFor($product->id, null, $this->site->id));
    }

    public function test_blank_quantity_creates_no_stock(): void
    {
        $this->actingAs($this->admin)->post(route('products.store'), $this->payload())
            ->assertRedirect(route('products.index', ['type' => 'raw_material']));

        $this->assertSame(0, StockMovement::count());
    }

    public function test_editing_the_quantity_posts_an_adjustment_for_the_difference(): void
    {
        $this->actingAs($this->admin)->post(route('products.store'), $this->payload(['stock_quantity' => 25]));
        $product = Product::where('name', 'Cotton Fabric')->firstOrFail();

        $this->put(route('products.update', $product), $this->payload(['stock_quantity' => 20, 'stock_original' => 25]))
            ->assertRedirect(route('products.index', ['type' => 'raw_material']));

        $adjustment = StockMovement::where('product_id', $product->id)->latest('id')->first();
        $this->assertSame('adjustment_out', $adjustment->type);
        $this->assertSame('physical_count', $adjustment->reason);
        $this->assertEquals(5, $adjustment->quantity);
        $this->assertEquals(20, StockMovement::balanceFor($product->id, null, $this->site->id));
    }

    public function test_an_untouched_quantity_does_not_undo_stock_moved_meanwhile(): void
    {
        $this->actingAs($this->admin)->post(route('products.store'), $this->payload(['stock_quantity' => 25]));
        $product = Product::where('name', 'Cotton Fabric')->firstOrFail();

        // Sold while the edit form (showing 25) was open.
        StockMovement::create([
            'product_id' => $product->id, 'site_id' => $this->site->id,
            'type' => 'sale', 'quantity' => 4, 'moved_at' => now(), 'created_by' => $this->admin->id,
        ]);

        $this->put(route('products.update', $product), $this->payload(['stock_quantity' => 25, 'stock_original' => 25]));

        $this->assertEquals(21, StockMovement::balanceFor($product->id, null, $this->site->id));
    }

    public function test_a_garment_form_takes_no_opening_stock(): void
    {
        $size = Attribute::create(['name' => 'Size']);
        $small = $size->values()->create(['value' => '14-16']);

        // Garment stock needs a lot with a cost and price — it is entered
        // from Opening Quantity, never from the product form.
        $this->actingAs($this->admin)->post(route('products.store'), $this->payload([
            'name' => 'Baby Frock', 'type' => 'finished_good', 'material_kind' => null, 'stock_quantity' => 25,
            'has_variants' => '1',
            'variants' => [['values' => [$size->id => $small->id], 'stock_quantity' => 10]],
        ]))->assertRedirect(route('products.index', ['type' => 'finished_good']))->assertSessionHasNoErrors();

        $this->assertTrue(Product::where('name', 'Baby Frock')->exists());
        $this->assertSame(0, StockMovement::count());
    }
}
