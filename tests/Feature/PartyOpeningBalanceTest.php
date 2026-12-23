<?php

namespace Tests\Feature;

use App\Models\Party;
use App\Models\User;
use Database\Seeders\LedgerAccountSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartyOpeningBalanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(LedgerAccountSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin);
    }

    private function save(Party $party, array $changes): void
    {
        $this->put(route('parties.update', $party), array_merge([
            'name' => $party->name, 'phone' => $party->phone,
            'is_customer' => $party->is_customer ? '1' : '0', 'is_supplier' => $party->is_supplier ? '1' : '0',
            'opening_balance' => $party->opening_balance, 'opening_balance_type' => $party->opening_balance_type,
        ], $changes))->assertSessionHasNoErrors();
    }

    public function test_an_opening_balance_added_by_editing_reaches_the_ledger(): void
    {
        // Created as a customer with nothing, then turned into a supplier we owe 50,000.
        $abdullah = Party::create(['name' => 'Abdullah', 'phone' => '0168765464', 'is_customer' => true, 'is_supplier' => false,
            'status' => true, 'opening_balance' => 0, 'opening_balance_type' => 'due']);
        $this->assertSame(0, $abdullah->lines()->count());

        $this->save($abdullah, ['is_customer' => '0', 'is_supplier' => '1', 'opening_balance' => '50000', 'opening_balance_type' => 'due']);

        $abdullah->refresh();
        $this->assertEquals(50000, $abdullah->payableBalance());
        $this->assertEquals(0, $abdullah->receivableBalance());
        $this->get(route('parties.ledger', $abdullah))->assertOk()->assertSee('50,000.00')->assertDontSee('No ledger transactions yet.');
    }

    public function test_changing_the_opening_balance_replaces_the_old_figure(): void
    {
        $karim = Party::create(['name' => 'Karim', 'phone' => '01700000009', 'is_customer' => true, 'is_supplier' => false,
            'status' => true, 'opening_balance' => 10000, 'opening_balance_type' => 'due']);
        $this->assertEquals(10000, $karim->receivableBalance());

        $this->save($karim, ['opening_balance' => '12500']);
        $this->assertEquals(12500, $karim->fresh()->receivableBalance());

        // Due → advance: they have paid us 3,000 ahead.
        $this->save($karim->fresh(), ['opening_balance' => '3000', 'opening_balance_type' => 'advance']);
        $this->assertEquals(-3000, $karim->fresh()->receivableBalance());

        // Cleared.
        $this->save($karim->fresh(), ['opening_balance' => '0']);
        $this->assertEquals(0, $karim->fresh()->receivableBalance());
    }

    public function test_editing_other_details_posts_nothing_new(): void
    {
        $rahim = Party::create(['name' => 'Rahim', 'phone' => '01700000010', 'is_customer' => true, 'is_supplier' => false,
            'status' => true, 'opening_balance' => 5000, 'opening_balance_type' => 'due']);
        $before = $rahim->lines()->count();

        $this->save($rahim, ['name' => 'Rahim Uddin', 'opening_balance' => '5000.00']);

        $this->assertSame($before, $rahim->fresh()->lines()->count());
    }
}
