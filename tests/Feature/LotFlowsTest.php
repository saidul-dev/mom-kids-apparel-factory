<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Lot;
use App\Models\Party;
use App\Models\Product;
use App\Models\Site;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\LedgerAccountSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LotFlowsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Site $factory;

    private Site $outlet;

    private Product $frock;

    private Lot $lot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(LedgerAccountSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);

        $this->factory = Site::create(['name' => 'Factory', 'code' => 'FAC-01', 'type' => 'Factory', 'status' => true]);
        $this->outlet = Site::create(['name' => 'Outlet', 'code' => 'OUT-01', 'type' => 'Outlet', 'status' => true]);
        $this->frock = Product::create([
            'name' => 'Girls Frock', 'type' => 'finished_good', 'sku' => 'FRK', 'category_id' => Category::create(['name' => 'Kids'])->id,
            'stock_unit_id' => Unit::create(['name' => 'Piece', 'short_name' => 'Pcs'])->id,
            'estimated_cost' => 0, 'selling_price' => 0, 'status' => true,
        ]);
        $this->lot = Lot::create([
            'lot_no' => 'FRK-01-STD', 'base_no' => 'FRK-01', 'product_id' => $this->frock->id, 'source' => 'opening', 'unit_cost' => 130, 'price' => 200,
        ]);
        StockMovement::create([
            'product_id' => $this->frock->id, 'lot_id' => $this->lot->id, 'site_id' => $this->factory->id, 'type' => 'initial_stock',
            'quantity' => 100, 'unit_cost' => 130, 'moved_at' => '2026-11-01', 'created_by' => $this->admin->id,
        ]);
    }

    public function test_a_transfer_moves_the_lot_between_sites(): void
    {
        $this->get(route('stock.transfers.create', ['from_site_id' => $this->factory->id]))->assertOk()->assertSee('FRK-01-STD');

        $this->post(route('stock.transfers.store'), [
            'from_site_id' => $this->factory->id, 'to_site_id' => $this->outlet->id, 'dispatched_at' => '2026-11-06',
            'items' => [['item' => "lot-{$this->lot->id}", 'quantity' => 40]],
        ])->assertSessionHasNoErrors();
        $this->post(route('stock.transfers.receive', StockTransfer::sole()))->assertSessionHas('success');

        $this->assertEquals(60, $this->lot->balanceAt($this->factory->id));
        $this->assertEquals(40, $this->lot->balanceAt($this->outlet->id));
        $this->assertEquals(130, StockMovement::where('type', 'transfer_in')->sole()->unit_cost);
    }

    public function test_a_transfer_cannot_send_more_than_the_lot_holds(): void
    {
        $this->post(route('stock.transfers.store'), [
            'from_site_id' => $this->factory->id, 'to_site_id' => $this->outlet->id, 'dispatched_at' => '2026-11-06',
            'items' => [['item' => "lot-{$this->lot->id}", 'quantity' => 101]],
        ])->assertSessionHasErrors('items.0.quantity');
    }

    public function test_an_adjustment_moves_the_lot_at_its_own_cost(): void
    {
        $this->get(route('stock.adjustment.index', ['site_id' => $this->factory->id, 'item' => "lot-{$this->lot->id}"]))
            ->assertOk()->assertSee('FRK-01-STD');

        foreach ([['out', 5, null], ['in', 2, 999]] as [$direction, $qty, $cost]) {
            $this->post(route('stock.adjustment.store'), [
                'site_id' => $this->factory->id, 'item' => "lot-{$this->lot->id}", 'direction' => $direction,
                'quantity' => $qty, 'unit_cost' => $cost, 'reason' => 'physical_count', 'moved_at' => '2026-11-07',
            ])->assertSessionHasNoErrors();
        }

        $this->assertEquals(97, $this->lot->balanceAt($this->factory->id));
        $this->assertEquals([130.0, 130.0], StockMovement::whereIn('type', ['adjustment_in', 'adjustment_out'])
            ->orderBy('id')->pluck('unit_cost')->map(fn ($c) => (float) $c)->all());
        $this->assertEquals(130, $this->lot->fresh()->unit_cost);
    }

    public function test_internal_consumption_of_a_garment_comes_out_of_its_lot(): void
    {
        $this->post(route('stock.internal-consumption.store'), [
            'site_id' => $this->factory->id, 'item' => "lot-{$this->lot->id}", 'quantity' => 3,
            'note' => 'Display samples', 'moved_at' => '2026-11-07',
        ])->assertSessionHasNoErrors();

        $movement = StockMovement::where('type', 'internal_consumption')->sole();
        $this->assertSame($this->lot->id, $movement->lot_id);
        $this->assertEquals(130, $movement->unit_cost);
        $this->assertEquals(97, $this->lot->balanceAt($this->factory->id));
    }

    public function test_buying_a_garment_makes_a_new_lot(): void
    {
        $supplier = Party::create(['name' => 'Supplier', 'phone' => '01700000009', 'is_supplier' => true, 'status' => true]);

        $this->post(route('purchases.store'), [
            'site_id' => $this->factory->id, 'party_id' => $supplier->id, 'purchase_date' => '2026-11-08',
            'items' => [['item' => "product-{$this->frock->id}", 'quantity' => 20, 'unit_cost' => 150]],
        ])->assertSessionHasNoErrors();

        $lot = Lot::where('source', 'purchase')->sole();
        $this->assertSame('FRK-02-STD', $lot->lot_no);
        $this->assertEquals(150, $lot->unit_cost);
        $this->assertNull($lot->price);
        $this->assertEquals(20, $lot->balanceAt($this->factory->id));
    }

    public function test_lots_are_listed_with_stock_per_site_and_their_page_shows_movements(): void
    {
        $this->get(route('lots.index'))->assertOk()
            ->assertSee('FRK-01-STD')->assertSee('Girls Frock')->assertSee('130.00')->assertSee('200.00');
        $this->get(route('lots.index', ['q' => 'nothing-like-this']))->assertOk()->assertDontSee('FRK-01-STD');

        $this->get(route('lots.show', $this->lot))->assertOk()
            ->assertSee('FRK-01-STD')->assertSee('Factory')->assertSee('100');
    }

    public function test_lot_labels_are_printed_from_the_barcode_page(): void
    {
        $this->get(route('products.barcode', ['lot' => $this->lot->id]))->assertOk()
            ->assertSee('FRK-01-STD')->assertSee('CODE128');
    }

    public function test_the_lots_page_keeps_the_inventory_menu_open(): void
    {
        $html = $this->get(route('lots.index'))->assertOk()->getContent();

        // The Inventory dropdown is the one holding the Lots link: it opens
        // and shows as the active menu while the lots page is on screen.
        $start = strpos($html, 'x-data="{ open: true }"');
        $this->assertNotFalse($start, 'No sidebar menu is open on the lots page.');
        $menu = substr($html, $start, strpos($html, '</div>', strpos($html, 'x-collapse', $start)) - $start);
        $this->assertStringContainsString('Inventory', $menu);
        $this->assertStringContainsString('href="'.route('lots.index').'"', $menu);
    }
}
