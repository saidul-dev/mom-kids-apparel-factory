<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\LedgerTransactionLine;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Site;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\LedgerAccountSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Site $factory;

    private Party $supplier;

    private Product $fabric;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(LedgerAccountSeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');

        $this->factory = Site::create(['name' => 'Factory', 'code' => 'FAC-01', 'type' => 'Factory', 'status' => true]);
        $this->supplier = Party::create(['name' => 'Fabric House', 'phone' => '01700000001', 'is_supplier' => true, 'is_customer' => false, 'status' => true]);

        $category = Category::create(['name' => 'Fabric']);
        $unit = Unit::create(['name' => 'Kilogram', 'short_name' => 'Kg']);
        $this->fabric = Product::create([
            'name' => 'Cotton Jersey', 'type' => 'raw_material', 'material_kind' => 'fabric', 'sku' => 'FAB-1', 'category_id' => $category->id,
            'stock_unit_id' => $unit->id, 'estimated_cost' => 0, 'selling_price' => 0, 'status' => true,
        ]);
    }

    public function test_purchase_adds_stock_and_posts_supplier_payable(): void
    {
        $this->actingAs($this->admin)
            ->post(route('purchases.store'), [
                'site_id' => $this->factory->id,
                'party_id' => $this->supplier->id,
                'purchase_date' => '2026-10-01',
                'discount' => 100,
                'items' => [
                    ['item' => "product-{$this->fabric->id}", 'quantity' => 50, 'unit_cost' => 400],
                ],
            ])
            ->assertRedirect();

        $purchase = Purchase::firstOrFail();
        $this->assertSame('PUR-000001', $purchase->purchase_no);
        $this->assertEquals(19900, (float) $purchase->total);

        $this->assertEquals(50, StockMovement::balanceFor($this->fabric->id, null, $this->factory->id));

        // Discount is spread into the stocked cost: 19,900 / 50 = 398.
        $this->assertEquals(398, (float) $this->fabric->fresh()->estimated_cost);

        $this->assertEquals(19900, $this->supplier->payableBalance());
        $this->assertEquals(19900, (float) LedgerTransactionLine::whereHas('account', fn ($q) => $q->where('code', 'inventory'))->sum('debit'));
    }

    public function test_purchase_rejects_a_non_supplier_party(): void
    {
        $customer = Party::create(['name' => 'Walk-in', 'phone' => '01700000002', 'is_customer' => true, 'is_supplier' => false, 'status' => true]);

        $this->actingAs($this->admin)
            ->post(route('purchases.store'), [
                'site_id' => $this->factory->id,
                'party_id' => $customer->id,
                'purchase_date' => '2026-10-01',
                'items' => [
                    ['item' => "product-{$this->fabric->id}", 'quantity' => 10, 'unit_cost' => 400],
                ],
            ])
            ->assertSessionHasErrors('party_id');

        $this->assertSame(0, Purchase::count());
    }

    public function test_purchase_screens_render(): void
    {
        $this->actingAs($this->admin)->get(route('purchases.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('purchases.create', ['site_id' => $this->factory->id]))->assertOk();
    }

    public function test_the_purchase_page_offers_to_pay_the_supplier(): void
    {
        $this->actingAs($this->admin)->post(route('purchases.store'), [
            'site_id' => $this->factory->id, 'party_id' => $this->supplier->id, 'purchase_date' => '2026-10-01',
            'items' => [['item' => "product-{$this->fabric->id}", 'quantity' => 10, 'unit_cost' => 400]],
        ]);
        $purchase = Purchase::firstOrFail();

        // Paying is done right on the purchase, for what is due on it.
        $this->get(route('purchases.show', $purchase))->assertOk()
            ->assertSee('Pay Supplier')
            ->assertSee('4,000.00')
            ->assertSee('action="'.route('purchases.payments.store', $purchase).'"', false);

        // The payments page still opens filled in from a link.
        $payUrl = route('payments.create', ['party_id' => $this->supplier->id, 'amount' => '4000.00', 'note' => 'PUR-000001']);
        $this->get($payUrl)->assertOk()
            ->assertSee('name="party_id" value="'.$this->supplier->id.'"', false)
            ->assertSee('value="4000.00"', false)
            ->assertSee('>PUR-000001</textarea>', false);
    }

    public function test_a_paid_off_supplier_shows_no_due(): void
    {
        $this->actingAs($this->admin)->post(route('purchases.store'), [
            'site_id' => $this->factory->id, 'party_id' => $this->supplier->id, 'purchase_date' => '2026-10-01',
            'items' => [['item' => "product-{$this->fabric->id}", 'quantity' => 10, 'unit_cost' => 400]],
        ]);
        $cash = \App\Models\LedgerAccount::where('group', 'cash_bank')->firstOrFail();
        $this->post(route('payments.store'), [
            'party_id' => $this->supplier->id, 'ledger_account_id' => $cash->id, 'amount' => 4000, 'payment_date' => '2026-10-02',
        ])->assertSessionHasNoErrors();

        $this->get(route('purchases.show', Purchase::firstOrFail()))->assertOk()
            ->assertSee('Paid up')
            ->assertDontSee('Pay Supplier');
    }

    private function purchaseWithPayment(array $payment)
    {
        return $this->actingAs($this->admin)->post(route('purchases.store'), $payment + [
            'site_id' => $this->factory->id, 'party_id' => $this->supplier->id, 'purchase_date' => '2026-10-01',
            'items' => [['item' => "product-{$this->fabric->id}", 'quantity' => 10, 'unit_cost' => 400]],
        ]);
    }

    public function test_a_part_payment_made_with_the_purchase_is_paid_out_and_the_rest_left_due(): void
    {
        $cash = \App\Models\LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();

        $this->purchaseWithPayment(['payment_status' => 'partial', 'paid_amount' => 1500, 'ledger_account_id' => $cash->id])
            ->assertSessionHasNoErrors()->assertRedirect();
        $purchase = Purchase::sole();

        $payment = \App\Models\Payment::sole();
        $this->assertSame($purchase->id, $payment->purchase_id);
        $this->assertEquals(1500, $purchase->paidAmount());
        $this->assertEquals(2500, $purchase->dueAmount());
        $this->assertEquals(2500, $this->supplier->payableBalance());

        $this->get(route('purchases.show', $purchase))->assertOk()
            ->assertSee('Partially paid')->assertSee('1,500.00')->assertSee('2,500.00')->assertSee($payment->payment_no);
    }

    public function test_a_fully_paid_purchase_pays_the_total_and_a_due_one_pays_nothing(): void
    {
        $cash = \App\Models\LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();

        $this->purchaseWithPayment(['payment_status' => 'paid', 'ledger_account_id' => $cash->id])->assertSessionHasNoErrors();
        $this->assertEquals(4000, (float) \App\Models\Payment::sole()->amount);
        $this->assertSame('paid', Purchase::sole()->paymentStatus());

        $this->purchaseWithPayment(['payment_status' => 'due'])->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Models\Payment::count());

        $this->purchaseWithPayment(['payment_status' => 'partial', 'paid_amount' => 4000, 'ledger_account_id' => $cash->id])
            ->assertSessionHasErrors('paid_amount');
        $this->purchaseWithPayment(['payment_status' => 'paid'])->assertSessionHasErrors('ledger_account_id');
        $this->assertSame(2, Purchase::count());
    }

    public function test_a_payment_made_later_on_the_purchase_page_or_from_payments_counts_on_the_purchase(): void
    {
        $cash = \App\Models\LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();
        $this->purchaseWithPayment([])->assertSessionHasNoErrors();
        $purchase = Purchase::sole();

        $this->post(route('purchases.payments.store', $purchase), [
            'amount' => 1000, 'ledger_account_id' => $cash->id, 'payment_date' => '2026-10-03',
        ])->assertSessionHasNoErrors()->assertRedirect(route('purchases.show', $purchase));
        $this->post(route('purchases.payments.store', $purchase), [
            'amount' => 3500, 'ledger_account_id' => $cash->id, 'payment_date' => '2026-10-03',
        ])->assertSessionHasErrors('amount');
        $this->assertEquals(1000, $purchase->fresh()->paidAmount());

        // From Accounts → Payments, against this purchase.
        $this->get(route('payments.create', ['party_id' => $this->supplier->id]))->assertOk()
            ->assertSee('name="purchase_id"', false)->assertSee($purchase->purchase_no);
        $this->post(route('payments.store'), [
            'party_id' => $this->supplier->id, 'ledger_account_id' => $cash->id, 'amount' => 3000,
            'payment_date' => '2026-10-04', 'purchase_id' => $purchase->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame('paid', $purchase->fresh()->paymentStatus());
    }
}
