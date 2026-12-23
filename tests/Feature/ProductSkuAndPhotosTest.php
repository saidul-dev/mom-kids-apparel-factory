<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductSkuAndPhotosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Category $category;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);

        $this->category = Category::create(['name' => 'Kids Wear']);
        $this->unit = Unit::create(['name' => 'Piece', 'short_name' => 'Pcs']);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Girls Frock',
            'type' => 'finished_good',
            'category_id' => $this->category->id,
            'stock_unit_id' => $this->unit->id,
            'estimated_cost' => 0,
            'selling_price' => 650,
            'reorder_level' => 0,
        ], $overrides);
    }

    public function test_sku_is_built_from_the_name(): void
    {
        $this->post(route('products.store'), $this->payload(['name' => 'Girls Silk Frock']))->assertSessionHasNoErrors();
        $this->post(route('products.store'), $this->payload(['name' => 'Silk Fabric', 'type' => 'raw_material', 'material_kind' => 'fabric']))->assertSessionHasNoErrors();
        $this->post(route('products.store'), $this->payload(['name' => 'Soft Fleece']))->assertSessionHasNoErrors();
        $this->post(route('products.store'), $this->payload(['name' => 'Kids Pajama Set Winter']))->assertSessionHasNoErrors();

        $this->assertSame(
            ['GSF-001', 'SF-001', 'SF-002', 'KPS-001'],
            Product::orderBy('id')->pluck('sku')->all()
        );
    }

    public function test_sku_preview_matches_what_save_will_use(): void
    {
        $this->post(route('products.store'), $this->payload(['name' => 'Silk Fabric', 'type' => 'raw_material', 'material_kind' => 'fabric']));

        $this->getJson(route('products.next-sku', ['name' => 'Soft Fleece']))->assertOk()->assertJson(['sku' => 'SF-002']);
        $this->getJson(route('products.next-sku', ['name' => 'Baby Romper']))->assertOk()->assertJson(['sku' => 'BR-001']);
    }

    public function test_barcode_is_generated_unless_one_is_given(): void
    {
        $this->post(route('products.store'), $this->payload())->assertSessionHasNoErrors();
        // A supplier's own barcode can be kept on fabric; garments are labelled by lot.
        $this->post(route('products.store'), $this->payload(['name' => 'Silk Fabric', 'type' => 'raw_material', 'material_kind' => 'fabric', 'barcode' => '8901234567890']))->assertSessionHasNoErrors();
        $this->post(route('products.store'), $this->payload(['name' => 'Baby Romper', 'barcode' => '8901234567891']))->assertSessionHasNoErrors();

        [$auto, $given, $garment] = Product::orderBy('id')->get()->all();
        $this->assertSame(Product::internalBarcode('20', $auto->id), $auto->barcode);
        $this->assertMatchesRegularExpression('/^20\d{11}$/', $auto->barcode);
        $this->assertSame('8901234567890', $given->barcode);
        $this->assertSame(Product::internalBarcode('20', $garment->id), $garment->barcode);
    }

    public function test_editing_keeps_the_generated_sku(): void
    {
        $this->post(route('products.store'), $this->payload());
        $product = Product::firstOrFail();

        $this->put(route('products.update', $product), $this->payload(['name' => 'Girls Party Frock']))
            ->assertSessionHasNoErrors();

        $this->assertSame('GF-001', $product->fresh()->sku);
        $this->assertNotNull($product->fresh()->barcode);
    }

    public function test_size_skus_are_generated_from_the_product_sku(): void
    {
        $size = Attribute::create(['name' => 'Size']);
        $m = $size->values()->create(['value' => 'M']);
        $l = $size->values()->create(['value' => 'L']);

        $this->post(route('products.store'), $this->payload([
            'has_variants' => '1',
            'variants' => [
                ['sku' => '', 'selling_price' => 650, 'values' => [$size->id => $m->id]],
                ['sku' => '', 'selling_price' => 680, 'values' => [$size->id => $l->id]],
            ],
        ]))->assertSessionHasNoErrors();

        $variants = Product::firstOrFail()->variants()->orderBy('id')->get();
        $this->assertSame(['GF-001-M', 'GF-001-L'], $variants->pluck('sku')->all());
        $this->assertSame(Product::internalBarcode('21', $variants[0]->id), $variants[0]->barcode);
    }

    public function test_finished_goods_take_multiple_photos(): void
    {
        Storage::fake('public');

        $this->post(route('products.store'), $this->payload([
            'image' => UploadedFile::fake()->image('front.jpg'),
            'gallery_images' => [
                UploadedFile::fake()->image('back.jpg'),
                UploadedFile::fake()->image('detail.jpg'),
                UploadedFile::fake()->image('model.jpg'),
            ],
        ]))->assertSessionHasNoErrors();

        $product = Product::firstOrFail();
        $this->assertNotNull($product->image_path);
        $this->assertSame(3, $product->images()->count());
    }

    public function test_product_form_renders(): void
    {
        $this->get(route('products.create'))->assertOk()->assertSee('More Photos')->assertSee('Generated on save');
    }

    /** A busy 3000×2400 camera-size JPEG — several MB, well over 2MB. */
    private function phonePhoto(string $name): UploadedFile
    {
        $img = imagecreatetruecolor(3000, 2400);
        for ($y = 0; $y < 2400; $y += 4) {
            for ($x = 0; $x < 3000; $x += 4) {
                imagefilledrectangle($img, $x, $y, $x + 3, $y + 3, imagecolorallocate($img, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'ph').'.jpg';
        imagejpeg($img, $path, 95);
        imagedestroy($img);

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    public function test_big_phone_photos_are_saved_under_100kb(): void
    {
        Storage::fake('public');
        $front = $this->phonePhoto('front.jpg');
        $this->assertGreaterThan(2048 * 1024, $front->getSize());

        $this->post(route('products.store'), $this->payload([
            'image' => $front,
            'gallery_images' => [$this->phonePhoto('back.jpg')],
        ]))->assertSessionHasNoErrors();

        $product = Product::firstOrFail();
        foreach ([$product->image_path, $product->images()->value('image_path')] as $path) {
            $this->assertNotNull($path);
            Storage::disk('public')->assertExists($path);
            $this->assertLessThanOrEqual(100 * 1024, Storage::disk('public')->size($path), "{$path} is over 100KB");
        }

        // Editing with a new photo is compressed the same way.
        $this->put(route('products.update', $product), $this->payload(['sku' => $product->sku, 'image' => $this->phonePhoto('new.jpg')]))
            ->assertSessionHasNoErrors();
        $this->assertLessThanOrEqual(100 * 1024, Storage::disk('public')->size($product->fresh()->image_path));
    }
}
