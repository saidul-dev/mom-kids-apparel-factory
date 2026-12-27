<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Cutting;
use App\Models\LedgerAccount;
use App\Models\Lot;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\Site;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\LedgerAccountSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CuttingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Site $factory;

    private Product $cotton;

    private Product $rib;

    private Product $frock;

    private Attribute $size;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');

        $this->seed(RolePermissionSeeder::class);
        $this->seed(LedgerAccountSeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);

        $this->factory = Site::create(['name' => 'Factory', 'code' => 'FAC-01', 'type' => 'Factory', 'status' => true]);
        $category = Category::create(['name' => 'Garments']);
        $gaj = Unit::create(['name' => 'Gaj (Yard)', 'short_name' => 'Gaj']);
        $pcs = Unit::create(['name' => 'Piece', 'short_name' => 'Pcs']);

        $this->cotton = Product::create([
            'name' => 'Cotton Fabric', 'type' => 'raw_material', 'material_kind' => 'fabric', 'sku' => 'FAB-1', 'category_id' => $category->id,
            'stock_unit_id' => $gaj->id, 'estimated_cost' => 0, 'selling_price' => 0, 'status' => true,
        ]);
        $this->rib = Product::create([
            'name' => 'Rib Fabric', 'type' => 'raw_material', 'material_kind' => 'fabric', 'sku' => 'FAB-2', 'category_id' => $category->id,
            'stock_unit_id' => $gaj->id, 'estimated_cost' => 0, 'selling_price' => 0, 'status' => true,
        ]);

        $this->size = Attribute::create(['name' => 'Size']);
        $small = $this->size->values()->create(['value' => '14-16', 'sort_order' => 0]);
        $this->size->values()->create(['value' => '16-18-20', 'sort_order' => 1]);

        $this->frock = Product::create([
            'name' => 'Baby Frock', 'type' => 'finished_good', 'sku' => 'FRK', 'category_id' => $category->id,
            'stock_unit_id' => $pcs->id, 'estimated_cost' => 0, 'selling_price' => 650, 'status' => true, 'has_variants' => true,
        ]);
        $variant = $this->frock->variants()->create(['sku' => 'FRK-14-16', 'selling_price' => 650, 'status' => true]);
        $variant->attributeValues()->attach($small->id, ['attribute_id' => $this->size->id]);

        foreach ([[$this->cotton, 300, 100], [$this->rib, 40, 50]] as [$fabric, $qty, $cost]) {
            StockMovement::create([
                'product_id' => $fabric->id, 'site_id' => $this->factory->id, 'type' => 'initial_stock',
                'quantity' => $qty, 'unit_cost' => $cost, 'moved_at' => '2026-12-01', 'created_by' => $this->admin->id,
            ]);
        }
    }

    private function cut(array $overrides = [])
    {
        return $this->post(route('cuttings.store'), $overrides + [
            'site_id' => $this->factory->id,
            'product_id' => $this->frock->id,
            'cutting_date' => '2026-12-22',
            'sizes' => [
                ['variant_id' => $this->frock->variants()->first()->id, 'pcs' => 120],
                ['size_value_id' => $this->size->values()->where('value', '16-18-20')->value('id'), 'pcs' => 80],
            ],
            'fabrics' => [
                ['item' => "product-{$this->cotton->id}", 'quantity' => 50, 'image' => UploadedFile::fake()->image('cotton.jpg')],
                ['item' => "product-{$this->rib->id}", 'quantity' => 10],
            ],
        ]);
    }

    private function lot(string $size): ProductionOrder
    {
        return ProductionOrder::whereHas('productVariant.attributeValues', fn ($q) => $q->where('value', $size))->firstOrFail();
    }

    private function balance(string $code): float
    {
        return LedgerAccount::where('code', $code)->firstOrFail()->lines()
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as bal')->value('bal');
    }

    public function test_a_cutting_makes_one_lot_per_size_and_issues_the_fabric(): void
    {
        $this->cut()->assertRedirect()->assertSessionHasNoErrors();

        $cutting = Cutting::with('fabrics', 'productionOrders')->sole();
        $this->assertSame('CUT-000001', $cutting->cutting_no);
        $this->assertCount(2, $cutting->productionOrders);
        $this->assertNotNull($cutting->fabrics->firstWhere('product_id', $this->cotton->id)->image_path);
        Storage::disk('public')->assertExists($cutting->fabrics->first()->image_path);

        // The missing size was added to the item.
        $this->assertCount(2, $this->frock->variants()->get());
        $this->assertSame('FRK-01-16-18-20', $this->lot('16-18-20')->production_no);
        $lot = Lot::where('lot_no', 'FRK-01-16-18-20')->firstOrFail();
        $this->assertSame('FRK-01', $lot->base_no);
        $this->assertSame('production', $lot->source);
        $this->assertSame($this->lot('16-18-20')->id, $lot->production_order_id);
        $this->assertSame(2, Lot::count());
        $this->assertEquals(120, $this->lot('14-16')->stageTotals()['cutting']);
        $this->assertEquals(80, $this->lot('16-18-20')->stageTotals()['cutting']);

        // Fabric left the stock once, and is shared 120:80 between the sizes.
        $this->assertEquals(250, StockMovement::balanceFor($this->cotton->id, null, $this->factory->id));
        $this->assertEquals(30, StockMovement::balanceFor($this->rib->id, null, $this->factory->id));
        $this->assertEquals(30, (float) $this->lot('14-16')->materials()->where('product_id', $this->cotton->id)->sum('quantity'));
        $this->assertEquals(20, (float) $this->lot('16-18-20')->materials()->where('product_id', $this->cotton->id)->sum('quantity'));
        $this->assertEquals(5500, $this->balance('work_in_progress'));
    }

    public function test_second_cutting_of_the_same_item_is_02(): void
    {
        $this->cut()->assertSessionHasNoErrors();
        $this->cut()->assertSessionHasNoErrors();

        $this->assertSame(['CUT-000001', 'CUT-000002'], Cutting::orderBy('id')->pluck('cutting_no')->all());
        $this->assertTrue(Lot::where('lot_no', 'FRK-02-14-16')->exists());
    }

    public function test_only_fabric_is_offered_and_accepted_on_a_cutting(): void
    {
        $button = Product::create([
            'name' => 'Button', 'type' => 'raw_material', 'material_kind' => 'accessory', 'sku' => 'BTN',
            'category_id' => $this->cotton->category_id, 'stock_unit_id' => $this->cotton->stock_unit_id,
            'estimated_cost' => 0, 'selling_price' => 0, 'status' => true,
        ]);
        StockMovement::create([
            'product_id' => $button->id, 'site_id' => $this->factory->id, 'type' => 'initial_stock',
            'quantity' => 500, 'unit_cost' => 2, 'moved_at' => '2026-12-01', 'created_by' => $this->admin->id,
        ]);

        $options = $this->get(route('cuttings.create', ['site_id' => $this->factory->id]))
            ->assertOk()->viewData('fabricOptions')->pluck('id');
        $this->assertContains("product-{$this->cotton->id}", $options);
        $this->assertNotContains("product-{$button->id}", $options);

        $this->cut(['fabrics' => [['item' => "product-{$button->id}", 'quantity' => 5]]])
            ->assertSessionHasErrors('fabrics.0.item');
        $this->assertSame(0, Cutting::count());
    }

    public function test_a_cutting_needs_pieces_and_enough_fabric(): void
    {
        $this->cut(['sizes' => [['variant_id' => $this->frock->variants()->first()->id, 'pcs' => 0]]])
            ->assertSessionHasErrors('sizes');
        $this->cut(['fabrics' => [['item' => "product-{$this->cotton->id}", 'quantity' => 301]]])
            ->assertSessionHasErrors('fabrics.0.quantity');

        $this->assertSame(0, Cutting::count());
        $this->assertEquals(300, StockMovement::balanceFor($this->cotton->id, null, $this->factory->id));
    }

    public function test_a_size_is_stocked_at_its_costing_which_then_locks(): void
    {
        $this->cut();
        $lot = $this->lot('14-16');
        foreach (['sewing', 'finishing'] as $stage) {
            $this->post(route('production-orders.stages.store', $lot), ['stage' => $stage, 'quantity' => 100, 'entry_date' => '2026-12-23']);
        }

        // No costing yet → can't go to Blister / Poly.
        $this->post(route('production-orders.stages.store', $lot), ['stage' => 'packing', 'quantity' => 100, 'entry_date' => '2026-12-23'])
            ->assertSessionHasErrors('quantity');

        $this->put(route('production-orders.costing.update', $lot), ['lines' => [
            ['name' => 'Fabric', 'amount' => 210],
            ['name' => 'Lace', 'amount' => 20],
            ['name' => 'Belt', 'amount' => 15],
        ]])->assertRedirect(route('cuttings.show', $lot->cutting_id));
        $this->assertEquals(245, $lot->fresh()->costPerPiece());

        $this->post(route('production-orders.stages.store', $lot), ['stage' => 'packing', 'quantity' => 100, 'entry_date' => '2026-12-24'])
            ->assertSessionHasNoErrors();

        $stocked = StockMovement::where('type', 'production')->sole();
        $this->assertEquals(100, $stocked->quantity);
        $this->assertEquals(245, $stocked->unit_cost);
        $stockLot = Lot::where('production_order_id', $lot->id)->sole();
        $this->assertSame($stockLot->id, $stocked->lot_id);
        $this->assertEquals(245, $stockLot->unit_cost);
        $this->assertNull($stockLot->price);
        $this->assertEquals(100, $stockLot->balanceAt($this->factory->id));
        $this->assertTrue($lot->fresh()->costingLocked());

        $this->put(route('production-orders.costing.update', $lot), ['lines' => [['name' => 'Fabric', 'amount' => 1]]]);
        $this->assertEquals(245, $lot->fresh()->costPerPiece());

        // The price can still be set once the cost is locked.
        $this->get(route('production-orders.costing.edit', $lot))->assertOk()->assertSee('Save Price');
        $this->patch(route('lots.update', $stockLot), ['price' => 380])->assertSessionHasNoErrors();
        $this->assertEquals(380, $stockLot->fresh()->price);
        $this->assertEquals(245, $stockLot->fresh()->unit_cost);
    }

    public function test_costing_saves_the_wholesale_price_on_the_lot(): void
    {
        $this->cut();
        $order = $this->lot('14-16');

        $this->put(route('production-orders.costing.update', $order), [
            'lines' => [['name' => 'Fabric', 'amount' => 300]],
            'price' => 450,
        ])->assertSessionHasNoErrors();

        $this->assertEquals(450, Lot::where('production_order_id', $order->id)->value('price'));
        $this->get(route('production-orders.costing.edit', $order))->assertOk()->assertSee('450');
    }

    public function test_completing_a_lot_clears_its_wip_even_when_costing_is_above_material(): void
    {
        $this->cut();
        $lot = $this->lot('14-16');
        $this->put(route('production-orders.costing.update', $lot), ['lines' => [['name' => 'Fabric', 'amount' => 100]]]);
        foreach (['sewing', 'finishing', 'packing'] as $stage) {
            $this->post(route('production-orders.stages.store', $lot), ['stage' => $stage, 'quantity' => 120, 'entry_date' => '2026-12-23']);
        }

        // Material on the lot: 30 Gaj × 100 + 6 Gaj × 50 = 3,300; stocked 120 × 100 = 12,000.
        $this->assertEquals(-8700, $lot->wipBalance());
        $this->post(route('production-orders.complete', $lot))->assertSessionHasNoErrors();
        $this->assertEquals(0, $lot->fresh()->wipBalance());
    }

    public function test_fabric_and_design_photos_can_be_changed_later(): void
    {
        $this->cut();
        $cutting = Cutting::sole();
        $rib = $cutting->fabrics()->where('product_id', $this->rib->id)->sole();

        $this->post(route('cuttings.fabrics.image', [$cutting, $rib]), ['image' => UploadedFile::fake()->image('rib.jpg')])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($rib->fresh()->image_path);

        $this->post(route('cuttings.fabrics.image', [$cutting, $rib]), ['remove' => 1]);
        $this->assertNull($rib->fresh()->image_path);

        $lot = $this->lot('14-16');
        $this->post(route('production-orders.design-image', $lot), ['image' => UploadedFile::fake()->image('design.jpg')])
            ->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists($lot->fresh()->design_image_path);
    }

    public function test_cutting_screens_render_and_the_floor_does_not_see_costing(): void
    {
        $this->cut();
        $cutting = Cutting::sole();

        $this->get(route('cuttings.create', ['site_id' => $this->factory->id]))->assertOk()->assertSee('Cotton Fabric');
        $this->get(route('cuttings.show', $cutting))->assertOk()->assertSee('CUT-000001')->assertSee('16-18-20')->assertSee('No costing yet')
            // Each size shows the lot no it is sold by.
            ->assertSee('FRK-01-14-16')->assertSee('FRK-01-16-18-20')->assertSee('Lot no');
        $this->get(route('production-orders.costing.edit', $this->lot('14-16')))->assertOk()->assertSee('False Fabric');

        $supervisor = User::factory()->create();
        $supervisor->assignRole('Production Supervisor');
        $this->actingAs($supervisor);
        $this->get(route('cuttings.show', $cutting))->assertOk()->assertDontSee('No costing yet');
        $this->get(route('production-orders.costing.edit', $this->lot('14-16')))->assertForbidden();
    }

    public function test_each_size_costing_opens_in_a_drawer_on_the_cutting_page(): void
    {
        $this->cut();
        $cutting = Cutting::sole();
        $small = $this->lot('14-16');
        $large = $this->lot('16-18-20');

        $html = $this->get(route('cuttings.show', $cutting))->assertOk()->getContent();
        foreach ([$small, $large] as $order) {
            $this->assertStringContainsString('action="'.route('production-orders.costing.update', $order).'"', $html);
            $this->assertStringContainsString('costing = '.$order->id, $html);
        }
        $this->assertStringContainsString('costing: null', $html);

        // Saved from the drawer: back on the cutting page, drawer closed.
        $this->from(route('cuttings.show', $cutting))
            ->put(route('production-orders.costing.update', $large), ['_costing' => $large->id, 'lines' => [['name' => 'Fabric', 'amount' => 260]], 'price' => 400])
            ->assertRedirect(route('cuttings.show', $cutting));
        $this->assertEquals(260, $large->fresh()->costPerPiece());

        // A mistake reopens that size's drawer with what was typed.
        $this->from(route('cuttings.show', $cutting))
            ->put(route('production-orders.costing.update', $small), ['_costing' => $small->id, 'lines' => [['name' => 'Fabric', 'amount' => 'abc']]])
            ->assertRedirect(route('cuttings.show', $cutting));
        $this->get(route('cuttings.show', $cutting))->assertOk()->assertSee('costing: '.$small->id, false);
    }

    public function test_the_cuttings_list_shows_every_cutting_with_its_progress(): void
    {
        $this->cut()->assertSessionHasNoErrors();
        $this->cut(['cutting_date' => '2026-12-23'])->assertSessionHasNoErrors();
        $this->post(route('production-orders.stages.store', $this->lot('14-16')), ['stage' => 'sewing', 'quantity' => 30, 'entry_date' => '2026-12-23']);

        $this->get(route('cuttings.index'))->assertOk()
            ->assertSeeInOrder(['CUT-000002', 'CUT-000001'])         // newest first
            ->assertSee('FRK-01')->assertSee('FRK-02')                 // lot series
            ->assertSee('Frock')
            ->assertSee('14-16')->assertSee('16-18-20')
            ->assertSee('200')                                         // pcs cut per cutting
            ->assertSee('Cotton Fabric')
            ->assertSee(route('cuttings.show', Cutting::where('cutting_no', 'CUT-000001')->sole()), false);

        // Each row opens the cutting: a View button, and a click anywhere on the row.
        $url = route('cuttings.show', Cutting::where('cutting_no', 'CUT-000001')->sole());
        $this->get(route('cuttings.index'))
            ->assertSee('data-href="'.$url.'"', false)
            ->assertSeeInOrder(['href="'.$url.'"', 'View'], false);

        // Search by cutting no, lot no or item.
        $this->get(route('cuttings.index', ['q' => 'CUT-000002']))->assertOk()->assertSee('CUT-000002')->assertDontSee('CUT-000001');
        $this->get(route('cuttings.index', ['q' => 'FRK-01']))->assertOk()->assertSee('CUT-000001')->assertDontSee('CUT-000002');
        $this->get(route('cuttings.index', ['q' => 'nothing-like-this']))->assertOk()->assertSee('No cuttings yet.');
    }

    public function test_the_sidebar_links_to_the_cuttings_list(): void
    {
        $this->get(route('production-orders.index'))->assertOk()->assertSee('href="'.route('cuttings.index').'"', false);
    }

    public function test_costing_starts_with_the_sizes_piece_rates(): void
    {
        $this->cut();
        $small = $this->lot('14-16');
        $large = $this->lot('16-18-20');
        \App\Models\PieceRate::create(['product_id' => $this->frock->id, 'stage' => 'sewing', 'rate' => 12]);
        \App\Models\PieceRate::create(['product_id' => $this->frock->id, 'product_variant_id' => $large->product_variant_id, 'stage' => 'sewing', 'rate' => 15]);
        \App\Models\PieceRate::create(['product_id' => $this->frock->id, 'stage' => 'finishing', 'rate' => 2]);

        // How a line looks inside the page's costingForm(...) data.
        $line = fn (string $name, $amount) => trim(substr((string) \Illuminate\Support\Js::from(['name' => $name, 'amount' => $amount]), 12, -2), '{}');

        // Sewing and finishing come in at this size's rates.
        $this->get(route('production-orders.costing.edit', $large))->assertOk()
            ->assertSee($line('Sewing (Silai)', 15), false)
            ->assertSee($line('Finishing / Iron', 2), false)
            ->assertDontSee($line('Poly / Packing', 0), false);
        $this->get(route('production-orders.costing.edit', $small))->assertOk()
            ->assertSee($line('Sewing (Silai)', 12), false);

        // A saved costing keeps what was typed; a missing sewing line is added.
        $this->put(route('production-orders.costing.update', $small), ['lines' => [
            ['name' => 'Fabric', 'amount' => 200], ['name' => 'Sewing (Silai)', 'amount' => 13],
        ]])->assertSessionHasNoErrors();
        $this->get(route('production-orders.costing.edit', $small))->assertOk()
            ->assertSee($line('Sewing (Silai)', 13), false)
            ->assertDontSee($line('Sewing (Silai)', 12), false)
            ->assertSee($line('Finishing / Iron', 2), false);
    }

    public function test_the_production_page_opens_costing_in_a_drawer_too(): void
    {
        $this->cut();
        $order = $this->lot('16-18-20');
        $page = route('production-orders.show', $order);

        $html = $this->get($page)->assertOk()->getContent();
        $this->assertStringContainsString('costing: false', $html);
        $this->assertStringContainsString('@click.prevent="costing = true"', $html);
        $this->assertStringContainsString('action="'.route('production-orders.costing.update', $order).'"', $html);

        // Saved from this page: back on this page, not the cutting.
        $this->from($page)
            ->put(route('production-orders.costing.update', $order), ['_costing' => $order->id, '_back' => 'production', 'lines' => [['name' => 'Fabric', 'amount' => 260]]])
            ->assertRedirect($page);
        $this->assertEquals(260, $order->fresh()->costPerPiece());

        // A mistake comes back with the drawer open.
        $this->from($page)
            ->put(route('production-orders.costing.update', $order), ['_costing' => $order->id, '_back' => 'production', 'lines' => [['name' => 'Fabric', 'amount' => 'abc']]])
            ->assertRedirect($page);
        $this->get($page)->assertOk()->assertSee('costing: true', false);
    }
}
