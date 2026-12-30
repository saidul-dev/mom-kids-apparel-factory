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

    private function orderWithPayment(array $payment)
    {
        return $this->post(route('sales-orders.store'), $payment + [
            'site_id' => $this->outlet->id,
            'party_id' => $this->customer->id,
            'order_date' => '2026-10-05',
            'discount' => 500,
            'items' => [['item' => "lot-{$this->lotA->id}", 'quantity' => 20, 'unit_price' => 250]],
        ]);
    }

    public function test_a_partial_payment_taken_with_the_order_is_collected_and_left_due_after_delivery(): void
    {
        $cash = LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();

        $this->orderWithPayment(['payment_status' => 'partial', 'paid_amount' => 1500, 'ledger_account_id' => $cash->id])
            ->assertSessionHasNoErrors()->assertRedirect();
        $order = SalesOrder::sole();

        $collection = \App\Models\Collection::sole();
        $this->assertSame($order->id, $collection->sales_order_id);
        $this->assertEquals(1500, (float) $collection->amount);
        $this->assertEquals(1500, $order->paidAmount());
        $this->assertEquals(3000, $order->dueAmount());
        $this->assertEquals(1500, $this->balance('cash_in_hand'));
        // Paid before delivery: the customer is in credit until billed.
        $this->assertEquals(-1500, $this->customer->receivableBalance());

        $this->post(route('sales-orders.deliver', $order))->assertSessionHas('success');
        $this->assertEquals(3000, $this->customer->fresh()->receivableBalance());

        $this->get(route('sales-orders.show', $order))->assertOk()
            ->assertSee('Partially paid')->assertSee('1,500.00')->assertSee('3,000.00')
            ->assertSee($collection->collection_no);
    }

    public function test_a_fully_paid_order_collects_the_total_and_a_due_order_collects_nothing(): void
    {
        $cash = LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();

        $this->orderWithPayment(['payment_status' => 'paid', 'ledger_account_id' => $cash->id])->assertSessionHasNoErrors();
        $this->assertEquals(4500, (float) \App\Models\Collection::sole()->amount);
        $this->assertEquals(0, SalesOrder::sole()->dueAmount());

        $this->orderWithPayment(['payment_status' => 'due'])->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Models\Collection::count());
    }

    public function test_a_partial_payment_must_be_less_than_the_total_and_name_where_the_money_went(): void
    {
        $cash = LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();

        $this->orderWithPayment(['payment_status' => 'partial', 'paid_amount' => 4500, 'ledger_account_id' => $cash->id])
            ->assertSessionHasErrors('paid_amount');
        $this->orderWithPayment(['payment_status' => 'partial', 'paid_amount' => 0, 'ledger_account_id' => $cash->id])
            ->assertSessionHasErrors('paid_amount');
        $this->orderWithPayment(['payment_status' => 'paid'])->assertSessionHasErrors('ledger_account_id');
        $this->assertSame(0, SalesOrder::count());
    }

    public function test_a_manager_can_take_the_payment_with_the_order(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole('Factory Manager');
        $cash = LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();

        $this->actingAs($manager)->get(route('sales-orders.create', ['site_id' => $this->outlet->id]))->assertOk()
            ->assertSee('name="payment_status"', false)->assertSee('Cash in Hand');
        $this->orderWithPayment(['payment_status' => 'paid', 'ledger_account_id' => $cash->id])->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Models\Collection::count());
    }

    public function test_a_payment_received_later_on_the_order_page_counts_on_the_order(): void
    {
        $cash = LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();
        $order = $this->order(20); // total 4500

        $this->get(route('sales-orders.show', $order))->assertOk()
            ->assertSee('Receive Payment')->assertSee('Not paid');

        $this->post(route('sales-orders.payments.store', $order), [
            'amount' => 2000, 'ledger_account_id' => $cash->id, 'collection_date' => '2026-10-07',
        ])->assertSessionHasNoErrors()->assertRedirect(route('sales-orders.show', $order));

        $order->refresh();
        $this->assertEquals(2000, $order->paidAmount());
        $this->assertEquals(2500, $order->dueAmount());
        $this->assertSame('2026-10-07', \App\Models\Collection::sole()->collection_date->toDateString());
        $this->assertEquals(2000, $this->balance('cash_in_hand'));

        // More than is due is refused; the rest clears it.
        $this->post(route('sales-orders.payments.store', $order), [
            'amount' => 2600, 'ledger_account_id' => $cash->id, 'collection_date' => '2026-10-08',
        ])->assertSessionHasErrors('amount');
        $this->post(route('sales-orders.payments.store', $order), [
            'amount' => 2500, 'ledger_account_id' => $cash->id, 'collection_date' => '2026-10-08',
        ])->assertSessionHasNoErrors();
        $this->assertSame('paid', $order->fresh()->paymentStatus());
        $this->get(route('sales-orders.show', $order))->assertOk()->assertDontSee('Receive Payment');
    }

    public function test_a_cancelled_order_takes_no_payment(): void
    {
        $cash = LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();
        $order = $this->order(20);
        $this->post(route('sales-orders.cancel', $order));

        $this->post(route('sales-orders.payments.store', $order), [
            'amount' => 100, 'ledger_account_id' => $cash->id, 'collection_date' => '2026-10-07',
        ])->assertSessionHas('error');
        $this->assertSame(0, \App\Models\Collection::count());
    }

    public function test_a_collection_from_accounts_can_be_put_against_an_order(): void
    {
        $cash = LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();
        $order = $this->order(20);

        // The customer's orders with something due are offered.
        $this->get(route('collections.create', ['party_id' => $this->customer->id]))->assertOk()
            ->assertSee('name="sales_order_id"', false)->assertSee($order->order_no);

        $this->post(route('collections.store'), [
            'party_id' => $this->customer->id, 'ledger_account_id' => $cash->id, 'amount' => 1000,
            'collection_date' => '2026-10-07', 'sales_order_id' => $order->id,
        ])->assertSessionHasNoErrors();
        $this->assertEquals(1000, $order->fresh()->paidAmount());

        // Another customer's order can't be used.
        $other = Party::create(['name' => 'Karim Store', 'phone' => '01700000004', 'is_customer' => true, 'status' => true]);
        $this->post(route('collections.store'), [
            'party_id' => $other->id, 'ledger_account_id' => $cash->id, 'amount' => 500,
            'collection_date' => '2026-10-07', 'sales_order_id' => $order->id,
        ])->assertSessionHasErrors('sales_order_id');
        $this->assertEquals(1000, $order->fresh()->paidAmount());
    }

    public function test_the_order_prints_as_a_cash_memo_in_seven_designs(): void
    {
        \App\Models\CompanySetting::current()->update([
            'name' => 'Meri Fashion', 'name_bn' => 'মেরী ফ্যাশন', 'business_line' => 'বাবাস্যুট ও পাইকারী বিক্রেতা',
            'proprietor' => 'মোঃ রেজাউল হাসান', 'address' => 'চক বাজার, ঢাকা', 'phone' => '01849-461361',
        ]);
        $order = $this->order(20); // 20 × 250 − 500 discount = 4,500

        $page = $this->get(route('sales-orders.show', $order));
        foreach ([1, 2, 3, 4, 5, 6, 7] as $design) {
            $page->assertSee(route('sales-orders.print', [$order, $design]));

            $this->get(route('sales-orders.print', [$order, $design]))->assertOk()
                ->assertSeeInOrder(['মেরী ফ্যাশন', 'Meri Fashion', 'বাবাস্যুট ও পাইকারী বিক্রেতা', 'প্রোঃ', 'মোঃ রেজাউল হাসান', 'চক বাজার, ঢাকা', '01849-461361'])
                ->assertSee('ক্যাশ মেমো')
                ->assertSee($order->order_no)
                ->assertSeeInOrder(['নাম', 'Rahim Traders', 'ঠিকানা'])
                ->assertSeeInOrder(['সংখ্যা', 'মালের বিবরণ', 'পিছ', 'দর', 'টাকা'])
                ->assertSeeInOrder(['Kids T-Shirt', 'KTS-1-01', '20', '250.00', '5,000.00'])
                ->assertSeeInOrder(['মোট', '5,000.00', 'ছাড়', '500.00', 'সর্বমোট', '4,500.00'])
                ->assertSee('চার হাজার পাঁচ শত টাকা মাত্র')
                ->assertSee('ক্রেতার স্বাক্ষর')
                ->assertSee('বিক্রেতার স্বাক্ষর')
                // Each memo can switch to the others.
                ->assertSee(route('sales-orders.print', [$order, $design === 7 ? 1 : $design + 1]));
        }

        $this->get(route('sales-orders.print', $order))->assertOk();
        $this->get(url("/admin/sales-orders/{$order->id}/print/8"))->assertNotFound();
    }

    public function test_amounts_are_spelled_out_in_bangla(): void
    {
        $this->assertSame('বারো হাজার ছয় শত টাকা মাত্র', \App\Support\AmountInWords::bangla(12600));
        $this->assertSame('এক লক্ষ পঁচিশ হাজার নিরানব্বই টাকা মাত্র', \App\Support\AmountInWords::bangla(125099));
        $this->assertSame('দুই কোটি তিন লক্ষ এক টাকা পঞ্চাশ পয়সা মাত্র', \App\Support\AmountInWords::bangla(20300001.50));
        $this->assertSame('শূন্য টাকা মাত্র', \App\Support\AmountInWords::bangla(0));
    }

    public function test_the_cash_memo_details_are_set_in_settings(): void
    {
        $this->put(route('settings.update'), [
            'name' => 'Meri Fashion', 'currency' => 'BDT', 'financial_year_start_month' => 7,
            'name_bn' => 'মেরী ফ্যাশন', 'business_line' => 'পাইকারী বিক্রেতা', 'proprietor' => 'মোঃ রেজাউল হাসান (রফিক)',
        ])->assertSessionHasNoErrors();

        $company = \App\Models\CompanySetting::current();
        $this->assertSame('মেরী ফ্যাশন', $company->name_bn);
        $this->assertSame('পাইকারী বিক্রেতা', $company->business_line);
        $this->assertSame('মোঃ রেজাউল হাসান (রফিক)', $company->proprietor);
        $this->get(route('settings.edit'))->assertOk()->assertSee('Cash Memo');
    }
}
