<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\LedgerAccount;
use App\Models\Lot;
use App\Models\Party;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\Site;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\LedgerAccountSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Site $outlet;

    private Party $customer;

    private Product $tshirt;

    private Lot $lotA;

    private Lot $lotB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(LedgerAccountSeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);

        $this->outlet = Site::create(['name' => 'Wholesale Outlet', 'code' => 'WO-01', 'type' => 'Outlet', 'status' => true]);
        $this->customer = Party::create(['name' => 'Rahim Traders', 'phone' => '01700000003', 'is_customer' => true, 'status' => true]);

        $category = Category::create(['name' => 'Garments']);
        $pcs = Unit::create(['name' => 'Piece', 'short_name' => 'Pcs']);
        $this->tshirt = Product::create([
            'name' => 'Kids T-Shirt', 'sku' => 'KTS-1', 'category_id' => $category->id,
            'stock_unit_id' => $pcs->id, 'estimated_cost' => 0, 'selling_price' => 250, 'status' => true,
        ]);

        // Two lots at the outlet: 30 pcs costed 100, and 10 pcs costed 140.
        $this->lotA = $this->stockLot('KTS-1-01', 30, 100, 250);
        $this->lotB = $this->stockLot('KTS-1-02', 10, 140, 300);
    }

    private function stockLot(string $baseNo, float $qty, float $cost, ?float $price): Lot
    {
        $lot = Lot::create([
            'lot_no' => "{$baseNo}-STD", 'base_no' => $baseNo, 'product_id' => $this->tshirt->id,
            'source' => 'opening', 'unit_cost' => $cost, 'price' => $price,
        ]);
        StockMovement::create([
            'product_id' => $this->tshirt->id, 'lot_id' => $lot->id, 'site_id' => $this->outlet->id, 'type' => 'transfer_in',
            'quantity' => $qty, 'unit_cost' => $cost, 'moved_at' => '2026-10-01', 'created_by' => $this->admin->id,
        ]);

        return $lot;
    }

    private function balance(string $code): float
    {
        return LedgerAccount::where('code', $code)->firstOrFail()->lines()
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as bal')->value('bal');
    }

    private function order(float $qty, array $lines = null): SalesOrder
    {
        $this->post(route('sales-orders.store'), [
            'site_id' => $this->outlet->id,
            'party_id' => $this->customer->id,
            'order_date' => '2026-10-05',
            'discount' => 500,
            'items' => $lines ?? [
                ['item' => "lot-{$this->lotA->id}", 'quantity' => $qty, 'unit_price' => 250],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        return SalesOrder::latest('id')->firstOrFail();
    }

    public function test_an_order_line_is_a_lot_and_delivery_takes_stock_from_that_lot(): void
    {
        $order = $this->order(20);

        $this->assertSame('pending', $order->status);
        $this->assertEquals(4500, (float) $order->total);
        $this->assertSame($this->lotA->id, $order->items->first()->lot_id);
        // Taking an order doesn't touch stock.
        $this->assertEquals(30, $this->lotA->balanceAt($this->outlet->id));

        $this->post(route('sales-orders.deliver', $order))->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('delivered', $order->status);
        $this->assertEquals(10, $this->lotA->balanceAt($this->outlet->id));
        $this->assertEquals(10, $this->lotB->balanceAt($this->outlet->id));
        $this->assertSame($this->lotA->id, StockMovement::where('type', 'sale')->sole()->lot_id);
        $this->assertEquals(4500, $this->customer->receivableBalance());
        $this->assertEquals(100, (float) $order->items->first()->unit_cost);
    }

    public function test_delivery_costs_each_line_at_its_own_lot_cost(): void
    {
        $order = $this->order(0, [
            ['item' => "lot-{$this->lotA->id}", 'quantity' => 10, 'unit_price' => 250],
            ['item' => "lot-{$this->lotB->id}", 'quantity' => 5, 'unit_price' => 280],
        ]);

        $this->post(route('sales-orders.deliver', $order))->assertSessionHas('success');

        // 10 × 100 + 5 × 140, not the item's average.
        $this->assertEquals(1700, $this->balance('cost_of_goods_sold'));
        $this->assertEquals([100.0, 140.0], $order->items()->orderBy('id')->pluck('unit_cost')->map(fn ($c) => (float) $c)->all());
    }

    public function test_delivery_is_blocked_when_the_lot_is_short_even_if_the_item_is_not(): void
    {
        $order = $this->order(0, [['item' => "lot-{$this->lotB->id}", 'quantity' => 12, 'unit_price' => 300]]);

        $this->post(route('sales-orders.deliver', $order))->assertSessionHas('error');

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertEquals(10, $this->lotB->balanceAt($this->outlet->id));
        $this->assertEquals(0, $this->customer->receivableBalance());
    }

    public function test_a_garment_must_be_ordered_by_lot(): void
    {
        $this->post(route('sales-orders.store'), [
            'site_id' => $this->outlet->id, 'party_id' => $this->customer->id, 'order_date' => '2026-10-05',
            'items' => [['item' => "product-{$this->tshirt->id}", 'quantity' => 1, 'unit_price' => 250]],
        ])->assertSessionHasErrors('items.0.item');
    }

    public function test_a_cancelled_order_cannot_be_delivered(): void
    {
        $order = $this->order(5);

        $this->post(route('sales-orders.cancel', $order))->assertSessionHas('success');
        $this->post(route('sales-orders.deliver', $order))->assertSessionHas('error');

        $this->assertEquals(30, $this->lotA->balanceAt($this->outlet->id));
    }

    public function test_a_scanned_lot_no_is_found_with_its_price_and_stock(): void
    {
        $this->getJson(route('sales-orders.lot-lookup', ['site_id' => $this->outlet->id, 'lot_no' => ' kts-1-02-std ']))
            ->assertOk()
            ->assertJson(['id' => "lot-{$this->lotB->id}", 'lot_no' => 'KTS-1-02-STD', 'price' => 300, 'balance' => 10]);

        $this->getJson(route('sales-orders.lot-lookup', ['site_id' => $this->outlet->id, 'lot_no' => 'NOPE-1']))
            ->assertNotFound();
    }

    public function test_sales_order_screens_render(): void
    {
        $order = $this->order(5);

        $this->get(route('sales-orders.index'))->assertOk()->assertSee($order->order_no);
        $this->get(route('sales-orders.create', ['site_id' => $this->outlet->id]))->assertOk()
            ->assertSee('KTS-1-01-STD')->assertSee('Scan');
        $this->get(route('sales-orders.show', $order))->assertOk()->assertSee('KTS-1-01-STD');
    }
}
