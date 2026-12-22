<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductMaterialKindTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin);
    }

    private function payload(array $extra = []): array
    {
        return $extra + [
            'name' => 'Net Fabric',
            'type' => 'raw_material',
            'category_id' => Category::firstOrCreate(['name' => 'Raw Material'])->id,
            'stock_unit_id' => Unit::firstOrCreate(['name' => 'Gaj (Yard)', 'short_name' => 'Gaj'])->id,
            'estimated_cost' => 120,
            'selling_price' => 0,
            'reorder_level' => 0,
        ];
    }

    public function test_a_raw_material_must_be_fabric_or_accessory(): void
    {
        $this->post(route('products.store'), $this->payload())->assertSessionHasErrors('material_kind');

        $this->post(route('products.store'), $this->payload(['material_kind' => 'fabric']))
            ->assertRedirect(route('products.index', ['type' => 'raw_material']));
        $this->assertSame('fabric', Product::where('name', 'Net Fabric')->value('material_kind'));
    }

    public function test_a_garment_never_keeps_a_material_kind(): void
    {
        $this->post(route('products.store'), $this->payload([
            'name' => 'Baby Frock', 'type' => 'finished_good', 'material_kind' => 'fabric', 'selling_price' => 650,
        ]))->assertRedirect(route('products.index', ['type' => 'finished_good']));

        $this->assertNull(Product::where('name', 'Baby Frock')->value('material_kind'));
    }

    public function test_the_lists_are_split_into_garments_and_fabric_and_accessories(): void
    {
        $this->post(route('products.store'), $this->payload(['material_kind' => 'fabric']));
        $this->post(route('products.store'), $this->payload(['name' => 'Lace', 'material_kind' => 'accessory']));
        $this->post(route('products.store'), $this->payload(['name' => 'Baby Frock', 'type' => 'finished_good', 'selling_price' => 650]));

        $this->get(route('products.index', ['type' => 'finished_good']))
            ->assertOk()->assertSee('Garments')->assertSee('Baby Frock')->assertDontSee('Net Fabric');

        $this->get(route('products.index', ['type' => 'raw_material', 'kind' => 'fabric']))
            ->assertOk()->assertSee('Fabric &amp; Accessories', false)->assertSee('Net Fabric')->assertDontSee('Baby Frock');

        $this->get(route('products.index', ['type' => 'raw_material', 'kind' => 'accessory']))
            ->assertOk()->assertSee('Lace')->assertDontSee('Net Fabric');

        // The menu already says the type, so the picker is left out.
        $this->get(route('products.create', ['type' => 'raw_material']))->assertOk()
            ->assertSee('What kind of material?')->assertDontSee('Item Type')
            ->assertSee('<input type="hidden" name="type" value="raw_material">', false);
        $this->get(route('products.create', ['type' => 'finished_good']))->assertOk()
            ->assertDontSee('Item Type')->assertSee('<input type="hidden" name="type" value="finished_good">', false);
        $this->get(route('products.create'))->assertOk()->assertSee('Item Type');
    }
}
