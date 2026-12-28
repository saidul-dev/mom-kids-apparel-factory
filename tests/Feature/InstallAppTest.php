<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The site installs as an app (PWA): a manifest with icons, a service
 * worker, and an Install App button in the admin panel.
 */
class InstallAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_manifest_describes_an_installable_app(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('Mom & Kids Apparel', $manifest['name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/admin/dashboard', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);

        $sizes = collect($manifest['icons'])->pluck('sizes')->all();
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);
        $this->assertContains('maskable', collect($manifest['icons'])->pluck('purpose')->all());

        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('icons/apple-touch-icon.png'));
    }

    public function test_the_login_page_and_admin_panel_link_the_app(): void
    {
        $this->withoutVite();

        $this->get(route('login'))->assertOk()
            ->assertSee('rel="manifest" href="/manifest.webmanifest"', false)
            ->assertSee('apple-touch-icon', false);

        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Admin');

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('rel="manifest" href="/manifest.webmanifest"', false)
            ->assertSee('Install App');
    }
}
