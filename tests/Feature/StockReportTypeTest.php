<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Site;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class StockReportTypeTest extends TestCase
{
    use RefreshDatabase;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('inventory.view'));
        $this->actingAs($user);
        $this->site = Site::create(['name' => 'Factory', 'code' => 'FAC-01', 'type' => 'Factory', 'status' => true]);
        $category = Category::create(['name' => 'Things']);
        $unit = Unit::create(['name' => 'Piece', 'short_name' => 'Pcs']);

        foreach (['Girls Frock' => 'finished_good', 'Red Button' => 'raw_material'] as $name => $type) {
            $product = Product::create([
                'name' => $name, 'sku' => strtoupper(substr($name, 0, 3)), 'type' => $type, 'category_id' => $category->id,
                'stock_unit_id' => $unit->id, 'estimated_cost' => 10, 'selling_price' => 20, 'status' => true,
            ]);
            // Garment stock sits in a lot; materials don't.
            $lot = $type === 'finished_good'
                ? Lot::create(['lot_no' => 'GIR-01-STD', 'base_no' => 'GIR-01', 'product_id' => $product->id, 'source' => 'opening', 'unit_cost' => 10])
                : null;
            StockMovement::create([
                'site_id' => $this->site->id, 'product_id' => $product->id, 'lot_id' => $lot?->id,
                'type' => 'initial_stock', 'quantity' => 5, 'unit_cost' => 10, 'moved_at' => '2026-12-01', 'created_by' => $user->id,
            ]);
        }
    }

    public function test_the_stock_report_shows_garments_unless_asked_for_more(): void
    {
        $report = fn (array $query = []) => $this->get(route('stock.report', ['site_id' => $this->site->id] + $query))->assertOk();

        $report()->assertSee('Girls Frock')->assertDontSee('Red Button');
        $report(['type' => 'raw_material'])->assertSee('Red Button')->assertDontSee('Girls Frock');
        $report(['type' => 'all'])->assertSee('Girls Frock')->assertSee('Red Button');

        // The filter is on the page, and the Filter button keeps the choice.
        $report(['type' => 'raw_material'])
            ->assertSee('Fabric &amp; Accessories', false)
            ->assertSee('<input type="hidden" name="type" value="raw_material">', false);
    }
}
