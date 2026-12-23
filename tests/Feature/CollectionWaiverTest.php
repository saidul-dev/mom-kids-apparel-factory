<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\LedgerAccount;
use App\Models\Party;
use App\Models\User;
use App\Services\LedgerService;
use Database\Seeders\LedgerAccountSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectionWaiverTest extends TestCase
{
    use RefreshDatabase;

    private Party $customer;

    private LedgerAccount $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(LedgerAccountSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin);

        $this->cash = LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();
        $this->customer = Party::create(['is_customer' => true, 'name' => 'Rahman Traders', 'phone' => '01711000000', 'status' => true]);

        // 21,200 due from a sale.
        LedgerService::post([
            'type' => 'sale', 'date' => '2026-12-01', 'narration' => 'Sale', 'reference' => null, 'created_by' => $admin->id,
            'lines' => [
                ['account' => 'accounts_receivable', 'party_id' => $this->customer->id, 'debit' => 21200],
                ['account' => 'sales_revenue', 'credit' => 21200],
            ],
        ]);
    }

    private function collect(float $amount, $waiver = null)
    {
        return $this->post(route('collections.store'), [
            'party_id' => $this->customer->id, 'ledger_account_id' => $this->cash->id,
            'amount' => $amount, 'waiver' => $waiver, 'collection_date' => '2026-12-20',
        ]);
    }

    private function balance(string $code): float
    {
        return (float) LedgerAccount::where('code', $code)->firstOrFail()->lines()
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as bal')->value('bal');
    }

    public function test_paying_20000_and_waiving_1200_clears_the_due(): void
    {
        $this->collect(20000, 1200)->assertSessionHasNoErrors()->assertRedirect();

        $this->assertEquals(0, $this->customer->receivableBalance());
        $this->assertEquals(20000, $this->balance('cash_in_hand'));
        $this->assertEquals(1200, $this->balance('discount_allowed'));

        $collection = Collection::sole();
        $this->assertEquals(1200, $collection->waiver);
        $this->get(route('collections.show', $collection))->assertOk()->assertSee('Waived')->assertSee('1,200.00');
        $this->get(route('collections.print', $collection))->assertOk()->assertSee('1,200.00');
        $this->get(route('collections.index'))->assertOk()->assertSee('1,200.00 waived');
    }

    public function test_the_waiver_cannot_go_past_what_is_left_due(): void
    {
        $this->collect(20000, 1500)->assertSessionHasErrors('waiver');
        $this->assertSame(0, Collection::count());
    }

    public function test_a_plain_collection_still_works_without_a_waiver(): void
    {
        $this->collect(5000)->assertSessionHasNoErrors();
        $this->assertEquals(16200, $this->customer->receivableBalance());
        $this->assertEquals(0, $this->balance('discount_allowed'));

        $this->collect(0)->assertSessionHasErrors('amount');
    }
}
