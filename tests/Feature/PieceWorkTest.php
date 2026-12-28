<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\PieceRate;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionPieceWork;
use App\Models\Site;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\LedgerAccountSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PieceWorkTest extends TestCase
{
    use RefreshDatabase;

    private Site $factory;

    private Product $frock;

    private ProductionOrder $order;

    private Employee $rahima;

    private Employee $karim;

    private Employee $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(LedgerAccountSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin);

        $this->factory = Site::create(['name' => 'Factory', 'code' => 'FAC-01', 'type' => 'Factory', 'status' => true]);

        $category = Category::create(['name' => 'Garments']);
        $silk = Product::create([
            'name' => 'Silk Fabric', 'type' => 'raw_material', 'material_kind' => 'fabric', 'sku' => 'FAB-1', 'category_id' => $category->id,
            'stock_unit_id' => Unit::create(['name' => 'Roll', 'short_name' => 'Roll'])->id,
            'estimated_cost' => 0, 'selling_price' => 0, 'status' => true,
        ]);
        $this->frock = Product::create([
            'name' => 'Girls Frock', 'sku' => 'FRK-1', 'category_id' => $category->id,
            'stock_unit_id' => Unit::create(['name' => 'Piece', 'short_name' => 'Pcs'])->id,
            'estimated_cost' => 0, 'selling_price' => 650, 'status' => true,
        ]);
        StockMovement::create([
            'product_id' => $silk->id, 'site_id' => $this->factory->id, 'type' => 'initial_stock',
            'quantity' => 20, 'unit_cost' => 10000, 'moved_at' => '2026-10-01', 'created_by' => $admin->id,
        ]);

        $this->post(route('production-orders.store'), [
            'site_id' => $this->factory->id,
            'item' => "product-{$this->frock->id}",
            'start_date' => '2026-10-02',
            'cut_quantity' => 500,
            'fabrics' => [['item' => "product-{$silk->id}", 'quantity' => 5]],
        ]);
        $this->order = ProductionOrder::firstOrFail();

        $this->rahima = $this->employee('Rahima', 'piece_rate');
        $this->karim = $this->employee('Karim', 'piece_rate');
        $this->manager = $this->employee('Floor Manager', 'flat', 10000);
    }

    private function employee(string $name, string $mode, ?float $flat = null): Employee
    {
        static $n = 0;
        $n++;

        $employee = Employee::create([
            'site_id' => $this->factory->id, 'name' => $name, 'phone' => "0171000000{$n}", 'email' => "e{$n}@example.test",
            'joining_date' => '2026-01-01', 'employment_type' => 'permanent', 'employment_status' => 'active',
        ]);
        $employee->salaryStructure()->create(['mode' => $mode, 'flat_amount' => $flat, 'effective_from' => '2026-01-01']);

        return $employee;
    }

    private function setRates(array $rates): void
    {
        $this->put(route('piece-rates.update'), ['rates' => [$this->frock->id => $rates]])->assertSessionHasNoErrors();
    }

    private function stage(string $stage, array $workers, string $date = '2026-10-05')
    {
        return $this->post(route('production-orders.stages.store', $this->order), [
            'stage' => $stage,
            'entry_date' => $date,
            'workers' => $workers,
        ]);
    }

    public function test_the_rate_chart_saves_and_clears_rates(): void
    {
        $this->setRates(['sewing' => 12, 'finishing' => 2, 'packing' => '']);

        $this->assertEquals(['sewing' => 12, 'finishing' => 2], PieceRate::pluck('rate', 'stage')->map(fn ($r) => (float) $r)->all());

        $this->setRates(['sewing' => 12.5, 'finishing' => '', 'packing' => 1]);

        $this->assertEquals(['packing' => 1, 'sewing' => 12.5], PieceRate::orderBy('stage')->pluck('rate', 'stage')->map(fn ($r) => (float) $r)->all());
        $this->get(route('piece-rates.index'))->assertOk()->assertSee('Girls Frock');
    }

    public function test_a_stage_entry_split_between_workers_records_what_each_earned(): void
    {
        $this->setRates(['sewing' => 12]);

        $this->stage('sewing', [
            ['employee_id' => $this->rahima->id, 'quantity' => 120],
            ['employee_id' => $this->karim->id, 'quantity' => 180],
        ])->assertSessionHasNoErrors();

        // The entry is the workers' total.
        $this->assertEquals(300, $this->order->stageTotals()['sewing']);
        $this->assertEquals(
            [$this->rahima->id => 1440, $this->karim->id => 2160],
            ProductionPieceWork::pluck('amount', 'employee_id')->map(fn ($a) => (float) $a)->all()
        );

        $this->get(route('production-orders.show', $this->order))->assertOk()->assertSee('Rahima: 120 pcs');
        $this->get(route('piece-works.index', ['from' => '2026-10-05']))->assertOk()
            ->assertSee('Karim')
            ->assertSee('3,600.00');
    }

    public function test_piece_work_needs_a_rate_a_piece_rate_worker_and_a_paid_stage(): void
    {
        $this->stage('sewing', [['employee_id' => $this->rahima->id, 'quantity' => 10]])->assertSessionHasErrors('workers');

        $this->setRates(['sewing' => 12]);
        $this->stage('sewing', [['employee_id' => $this->manager->id, 'quantity' => 10]])->assertSessionHasErrors('workers');
        $this->stage('cutting', [['employee_id' => $this->rahima->id, 'quantity' => 10]])->assertSessionHasErrors('workers');
        // Still can't record more than the previous stage handed over.
        $this->stage('sewing', [['employee_id' => $this->rahima->id, 'quantity' => 501]])->assertSessionHasErrors('quantity');

        $this->assertSame(0, ProductionPieceWork::count());
        $this->assertEquals(0, $this->order->stageTotals()['sewing']);
    }

    public function test_payroll_pays_piece_rate_workers_for_the_months_pieces(): void
    {
        $this->setRates(['sewing' => 12, 'finishing' => 2]);
        $this->stage('sewing', [['employee_id' => $this->rahima->id, 'quantity' => 300]]);
        $this->stage('finishing', [['employee_id' => $this->rahima->id, 'quantity' => 100]]);
        // Next month's work belongs to next month's run.
        $this->stage('finishing', [['employee_id' => $this->rahima->id, 'quantity' => 50]], '2026-11-02');

        $this->post(route('payroll-runs.store'), ['site_id' => $this->factory->id, 'month' => 10, 'year' => 2026])
            ->assertSessionHasNoErrors();

        $run = PayrollRun::firstOrFail();
        $items = $run->items()->get()->keyBy('employee_id');

        // 300 × 12 + 100 × 2. Karim did no piece work, so gets no line.
        $this->assertEquals(3800, (float) $items[$this->rahima->id]->gross_amount);
        $this->assertEquals(400, (float) $items[$this->rahima->id]->piece_quantity);
        $this->assertEquals(3800, (float) $items[$this->rahima->id]->net_amount);
        $this->assertArrayNotHasKey($this->karim->id, $items->all());
        $this->assertEquals(10000, (float) $items[$this->manager->id]->gross_amount);

        $this->get(route('payroll-runs.show', $run))->assertOk()->assertSee('400 pcs');
        $this->get(route('payroll-runs.items.payslip', $items[$this->rahima->id]))->assertOk()
            ->assertSee('Girls Frock — Sewing')
            ->assertSee('3,600.00')
            ->assertSee('3,800.00');
    }

    public function test_a_size_can_have_its_own_rate_and_others_fall_back_to_the_item_rate(): void
    {
        $size = \App\Models\Attribute::create(['name' => 'Size']);
        $sized = Product::create([
            'name' => 'Panjabi', 'sku' => 'P-001', 'type' => 'finished_good', 'category_id' => $this->frock->category_id,
            'stock_unit_id' => $this->frock->stock_unit_id, 'estimated_cost' => 0, 'selling_price' => 0, 'status' => true, 'has_variants' => true,
        ]);
        $variants = [];
        foreach (['14-16', '16-18-20'] as $label) {
            $value = $size->values()->create(['value' => $label]);
            $variants[$label] = $sized->variants()->create(['sku' => "P-001-{$label}", 'selling_price' => 0, 'status' => true]);
            $variants[$label]->attributeValues()->attach($value->id, ['attribute_id' => $size->id]);
        }

        // Sewing: 12 for every size, 15 for the big one.
        $this->put(route('piece-rates.update'), [
            'rates' => [$sized->id => ['sewing' => 12]],
            'size_rates' => [$variants['16-18-20']->id => ['sewing' => 15], $variants['14-16']->id => ['sewing' => '']],
        ])->assertSessionHasNoErrors();

        $this->assertEquals(12, PieceRate::rateFor($sized->id, $variants['14-16']->id, 'sewing'));
        $this->assertEquals(15, PieceRate::rateFor($sized->id, $variants['16-18-20']->id, 'sewing'));
        $this->assertNull(PieceRate::rateFor($sized->id, $variants['14-16']->id, 'finishing'));

        // The chart lists each size under its item, showing its own rate.
        $this->get(route('piece-rates.index'))->assertOk()
            ->assertSee('16-18-20')
            ->assertSee('name="size_rates['.$variants['16-18-20']->id.'][sewing]"', false)
            ->assertSee('value="15.00"', false);

        // Work on each size is paid at that size's rate.
        foreach ($variants as $label => $variant) {
            $this->post(route('production-orders.store'), [
                'site_id' => $this->factory->id, 'item' => "variant-{$variant->id}", 'start_date' => '2026-10-02', 'cut_quantity' => 50,
                'fabrics' => [['item' => 'product-'.Product::where('sku', 'FAB-1')->value('id'), 'quantity' => 1]],
            ])->assertSessionHasNoErrors();
            $order = ProductionOrder::where('product_variant_id', $variant->id)->sole();
            $this->post(route('production-orders.stages.store', $order), [
                'stage' => 'sewing', 'entry_date' => '2026-10-05', 'workers' => [['employee_id' => $this->rahima->id, 'quantity' => 10]],
            ])->assertSessionHasNoErrors();
        }
        $this->assertEquals([120.0, 150.0], ProductionPieceWork::orderBy('id')->pluck('amount')->map(fn ($a) => (float) $a)->all());

        // Clearing the size's own rate sends it back to the item rate.
        $this->put(route('piece-rates.update'), [
            'rates' => [$sized->id => ['sewing' => 12]],
            'size_rates' => [$variants['16-18-20']->id => ['sewing' => '']],
        ])->assertSessionHasNoErrors();
        $this->assertEquals(12, PieceRate::rateFor($sized->id, $variants['16-18-20']->id, 'sewing'));
    }

    public function test_an_items_sizes_fold_away_unless_one_has_its_own_rate(): void
    {
        $size = \App\Models\Attribute::create(['name' => 'Size']);
        $items = [];
        foreach (['P-001' => 'Panjabi', 'F-001' => 'Frock Two'] as $sku => $name) {
            $items[$sku] = Product::create([
                'name' => $name, 'sku' => $sku, 'type' => 'finished_good', 'category_id' => $this->frock->category_id,
                'stock_unit_id' => $this->frock->stock_unit_id, 'estimated_cost' => 0, 'selling_price' => 0, 'status' => true, 'has_variants' => true,
            ]);
            foreach (['14-16', '16-18-20'] as $label) {
                $value = $size->values()->firstOrCreate(['value' => $label]);
                $v = $items[$sku]->variants()->create(['sku' => "{$sku}-{$label}", 'selling_price' => 0, 'status' => true]);
                $v->attributeValues()->attach($value->id, ['attribute_id' => $size->id]);
            }
        }
        // Only the Panjabi has a size with its own rate.
        PieceRate::create(['product_id' => $items['P-001']->id, 'product_variant_id' => $items['P-001']->variants->first()->id, 'stage' => 'sewing', 'rate' => 15]);

        $page = $this->get(route('piece-rates.index'))->assertOk();
        $page->assertSee('data-item="'.$items['P-001']->id.'" x-data="{ open: true }"', false)
            ->assertSee('data-item="'.$items['F-001']->id.'" x-data="{ open: false }"', false)
            ->assertSee('2 sizes')
            ->assertSee('1 own rate')
            ->assertSee('Expand all')
            ->assertSee('Collapse all');
    }

    public function test_a_worker_can_be_paid_from_the_piece_work_page_as_an_advance(): void
    {
        $this->setRates(['sewing' => 12]);
        $this->stage('sewing', [['employee_id' => $this->rahima->id, 'quantity' => 300]]); // earns 3,600
        $cash = \App\Models\LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();

        $this->post(route('piece-works.payments.store'), [
            'employee_id' => $this->rahima->id,
            'amount' => 1000,
            'ledger_account_id' => $cash->id,
            'payment_date' => '2026-10-10',
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Booked as a salary advance the month's payroll cuts in full.
        $advance = \App\Models\SalaryAdvance::firstOrFail();
        $this->assertSame($this->rahima->id, $advance->employee_id);
        $this->assertEquals(1000, (float) $advance->amount);
        $this->assertNull($advance->installment);
        $this->assertSame([10, 2026], [$advance->start_month, $advance->start_year]);
        $this->assertNotNull($advance->ledger_transaction_id);

        // The sheet shows what was paid in the dates and what is left.
        $this->get(route('piece-works.index', ['from' => '2026-10-01', 'to' => '2026-10-31']))->assertOk()
            ->assertSee('Paid')
            ->assertSee('1,000.00')
            ->assertSee('2,600.00')
            ->assertSee(route('piece-works.payments.store'));
        // Outside the dates the payment isn't counted.
        $this->get(route('piece-works.index', ['from' => '2026-10-01', 'to' => '2026-10-09']))->assertOk()
            ->assertDontSee('1,000.00');

        $this->post(route('payroll-runs.store'), ['site_id' => $this->factory->id, 'month' => 10, 'year' => 2026]);
        $item = PayrollRun::firstOrFail()->items()->where('employee_id', $this->rahima->id)->firstOrFail();
        $this->assertEquals(1000, (float) $item->advance_recovery);
        $this->assertEquals(2600, (float) $item->net_amount);
    }

    public function test_only_piece_rate_workers_can_be_paid_from_the_piece_work_page(): void
    {
        $cash = \App\Models\LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();

        $this->post(route('piece-works.payments.store'), [
            'employee_id' => $this->manager->id, 'amount' => 500,
            'ledger_account_id' => $cash->id, 'payment_date' => '2026-10-10',
        ])->assertSessionHasErrors('employee_id');
        $this->post(route('piece-works.payments.store'), [
            'employee_id' => $this->rahima->id, 'amount' => 0,
            'ledger_account_id' => $cash->id, 'payment_date' => '2026-10-10',
        ])->assertSessionHasErrors('amount');

        $this->assertSame(0, \App\Models\SalaryAdvance::count());
    }

    public function test_paying_after_a_draft_payroll_updates_its_advance_cut(): void
    {
        $this->setRates(['sewing' => 12]);
        $this->stage('sewing', [['employee_id' => $this->rahima->id, 'quantity' => 300]]); // earns 3,600
        $this->post(route('payroll-runs.store'), ['site_id' => $this->factory->id, 'month' => 10, 'year' => 2026]);
        $run = PayrollRun::firstOrFail();
        $cash = \App\Models\LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();

        $this->post(route('piece-works.payments.store'), [
            'employee_id' => $this->rahima->id, 'amount' => 1000,
            'ledger_account_id' => $cash->id, 'payment_date' => '2026-10-20',
        ])->assertSessionHasNoErrors();

        $item = $run->items()->where('employee_id', $this->rahima->id)->firstOrFail();
        $this->assertEquals(1000, (float) $item->advance_recovery);
        $this->assertEquals(2600, (float) $item->net_amount);
        $this->assertEquals((float) $run->items()->sum('net_amount'), (float) $run->fresh()->total_amount);
    }

    public function test_paying_after_the_months_payroll_is_approved_cuts_it_next_month(): void
    {
        $this->setRates(['sewing' => 12]);
        $this->stage('sewing', [['employee_id' => $this->rahima->id, 'quantity' => 300]]);
        $this->post(route('payroll-runs.store'), ['site_id' => $this->factory->id, 'month' => 10, 'year' => 2026]);
        $run = PayrollRun::firstOrFail();
        $run->update(['status' => 'approved']);
        $before = (float) $run->items()->where('employee_id', $this->rahima->id)->value('net_amount');
        $cash = \App\Models\LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();

        $this->post(route('piece-works.payments.store'), [
            'employee_id' => $this->rahima->id, 'amount' => 1000,
            'ledger_account_id' => $cash->id, 'payment_date' => '2026-10-20',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'November 2026'));

        $advance = \App\Models\SalaryAdvance::firstOrFail();
        $this->assertSame([11, 2026], [$advance->start_month, $advance->start_year]);
        // The approved run is left as it was.
        $this->assertEquals($before, (float) $run->items()->where('employee_id', $this->rahima->id)->value('net_amount'));

        // November's pieces pay it back.
        $this->stage('sewing', [['employee_id' => $this->rahima->id, 'quantity' => 100]], '2026-11-03');
        $this->post(route('payroll-runs.store'), ['site_id' => $this->factory->id, 'month' => 11, 'year' => 2026]);
        $nov = PayrollRun::where('month', 11)->firstOrFail()->items()->where('employee_id', $this->rahima->id)->firstOrFail();
        $this->assertEquals(1000, (float) $nov->advance_recovery);
        $this->assertEquals(200, (float) $nov->net_amount);
    }
}
