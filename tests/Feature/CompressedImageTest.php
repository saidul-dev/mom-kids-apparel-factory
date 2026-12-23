<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\User;
use App\Support\CompressedImage;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CompressedImageTest extends TestCase
{
    use RefreshDatabase;

    private function noisy(string $ext, int $w = 2400, int $h = 1800): UploadedFile
    {
        $img = imagecreatetruecolor($w, $h);
        for ($y = 0; $y < $h; $y += 4) {
            for ($x = 0; $x < $w; $x += 4) {
                imagefilledrectangle($img, $x, $y, $x + 3, $y + 3, imagecolorallocate($img, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'ci').'.'.$ext;
        $ext === 'png' ? imagepng($img, $path) : imagejpeg($img, $path, 95);
        imagedestroy($img);

        return new UploadedFile($path, "photo.{$ext}", $ext === 'png' ? 'image/png' : 'image/jpeg', null, true);
    }

    public function test_a_big_png_becomes_a_jpeg_under_100kb(): void
    {
        Storage::fake('public');
        $file = $this->noisy('png');
        $this->assertGreaterThan(1024 * 1024, $file->getSize());

        $path = CompressedImage::store($file, 'products');

        $this->assertStringEndsWith('.jpg', $path);
        $this->assertLessThanOrEqual(100 * 1024, Storage::disk('public')->size($path));
        $this->assertNotFalse(imagecreatefromstring(Storage::disk('public')->get($path)));
    }

    public function test_a_small_photo_is_kept_as_it_is(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('tiny.png', 80, 80);

        $path = CompressedImage::store($file, 'products');

        $this->assertStringEndsWith('.png', $path);
        $this->assertSame($file->getSize(), Storage::disk('public')->size($path));
    }

    public function test_a_brand_logo_from_a_phone_is_saved_under_100kb(): void
    {
        Storage::fake('public');
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $this->actingAs($admin)->post(route('brands.store'), ['name' => 'Mom & Kids', 'logo' => $this->noisy('jpg', 3000, 2400)])
            ->assertSessionHasNoErrors();

        $this->assertLessThanOrEqual(100 * 1024, Storage::disk('public')->size(Brand::sole()->logo_path));
    }
}
