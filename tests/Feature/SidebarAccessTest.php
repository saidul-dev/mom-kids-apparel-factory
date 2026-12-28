<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The sidebar only offers pages the user may open: no menu item of any
 * default role leads to "Access Denied".
 */
class SidebarAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
    }

    public static function roles(): array
    {
        return [
            'Super Admin' => ['admin@businesserp.test'],
            'Admin' => ['owner@businesserp.test'],
            'Factory Manager' => ['manager@businesserp.test'],
            'Production Supervisor' => ['supervisor@businesserp.test'],
            'Shop Manager' => ['shop@businesserp.test'],
            'Employee' => ['employee@businesserp.test'],
        ];
    }

    /**
     * @dataProvider roles
     */
    public function test_every_sidebar_link_opens_for_the_role(string $email): void
    {
        $user = User::where('email', $email)->sole();
        // A user with several sites picks one first.
        $this->actingAs($user)->withSession(['current_site_id' => $user->sites()->value('sites.id')]);

        $html = $this->get(route('dashboard'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<nav class="sidebar-scroll.*?</nav>#s', $html, $nav));
        preg_match_all('#href="([^"]+)"#', $nav[0], $links);

        $denied = [];
        foreach (array_unique($links[1]) as $url) {
            $url = html_entity_decode($url);
            if (! str_starts_with($url, url('/'))) {
                continue;
            }
            $status = $this->get($url)->getStatusCode();
            if ($status === 403) {
                $denied[] = $url;
            }
        }

        $this->assertSame([], $denied, "{$email} is offered pages it can't open.");
    }

    public function test_the_shop_manager_menu_keeps_what_the_shop_uses(): void
    {
        $this->actingAs(User::where('email', 'shop@businesserp.test')->sole());

        $this->get(route('dashboard'))->assertOk()
            ->assertSee(route('sales-orders.index'))
            ->assertSee(route('stock.report'))
            ->assertSee(route('stock.transfers.index'))
            ->assertDontSee(route('stock.internal-consumption.index'))
            ->assertDontSee(route('stock.adjustment.index'))
            ->assertDontSee(route('stock.initial.index'))
            ->assertDontSee(route('leave-requests.index'))
            ->assertDontSee(route('attendance.summary'));

        $this->get(route('leave-requests.index'))->assertForbidden();
    }
}
