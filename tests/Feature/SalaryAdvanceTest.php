<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LedgerAccount;
use App\Models\PayrollRun;
use App\Models\SalaryAdvance;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\LedgerAccountSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalaryAdvanceTest extends TestCase
{
    use RefreshDatabase;

    private Site $factory;

    private Employee $rahima;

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

        $this->factory = Site::create(['name' => 'Factory', 'code' => 'FAC-01', 'type' => 'Factory', 'status' => true]);
        $this->cash = LedgerAccount::where('code', 'cash_in_hand')->firstOrFail();

        $this->rahima = Employee::create([
            'site_id' => $this->factory->id, 'name' => 'Rahima Begum', 'phone' => '01710000001', 'email' => 'r@example.test',
            'joining_date' => '2026-01-01', 'employment_type' => 'permanent', 'employment_status' => 'active',
        ]);
        $this->rahima->salaryStructure()->create(['mode' => 'flat', 'flat_amount' => 12000, 'effective_from' => '2026-01-01']);
    }

    private function give(array $overrides = [])
    {
        return $this->post(route('salary-advances.store'), $overrides + [
            'employee_id' => $this->rahima->id,
            'advance_date' => '2026-10-10',
            'amount' => 5000,
            'installment' => 2000,
            'start_month' => '2026-10',
            'paid_from_account_id' => $this->cash->id,
        ]);
    }

    private function balance(string $code): float
    {
        return (float) LedgerAccount::where('code', $code)->firstOrFail()->lines()
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as bal')->value('bal');
    }

    private function runPayroll(int $month): PayrollRun
    {
        $this->post(route('payroll-runs.store'), ['site_id' => $this->factory->id, 'month' => $month, 'year' => 2026])->assertSessionHasNoErrors();
        $run = PayrollRun::where('month', $month)->firstOrFail();
        $run->items()->update(['paid_from_account_id' => $this->cash->id]);

        return $run;
    }

    public function test_giving_an_advance_pays_it_out_of_cash(): void
    {
        $this->give()->assertRedirect()->assertSessionHasNoErrors();

        $advance = SalaryAdvance::sole();
        $this->assertSame('ADV-00001', $advance->advance_no);
        $this->assertEquals(5000, $this->balance('employee_advance'));
        $this->assertEquals(-5000, $this->balance('cash_in_hand'));

        $this->get(route('salary-advances.index'))->assertOk()->assertSee('ADV-00001')->assertSee('5,000.00');
        $this->get(route('salary-advances.show', $advance))->assertOk()->assertSee('Rahima Begum');
        $this->get(route('salary-advances.create'))->assertOk();
    }

    public function test_installments_are_cut_from_each_salary_until_paid_back(): void
    {
        $this->give();

        // October: 2,000 cut, 10,000 paid. December needs only the last 1,000.
        foreach ([10 => 2000, 11 => 2000, 12 => 1000] as $month => $cut) {
            $run = $this->runPayroll($month);
            $item = $run->items()->sole();
            $this->assertEquals($cut, $item->advance_recovery, "month $month");
            $this->assertEquals(12000 - $cut, $item->net_amount);
            $this->patch(route('payroll-runs.approve', $run))->assertSessionHasNoErrors();
        }

        $this->assertEquals(0, SalaryAdvance::outstandingFor($this->rahima->id));
        $this->assertEquals(0, $this->balance('employee_advance'));
        // Full salary is the expense; cash out = advance + the three net salaries.
        $this->assertEquals(36000, $this->balance('salary_expense'));
        $this->assertEquals(-(5000 + 10000 + 10000 + 11000), $this->balance('cash_in_hand'));
    }

    public function test_cutting_waits_for_the_start_month_and_blank_installment_takes_it_all(): void
    {
        $this->give(['installment' => null, 'start_month' => '2026-11']);

        $this->assertEquals(0, $this->runPayroll(10)->items()->sole()->advance_recovery);
        $this->assertEquals(5000, $this->runPayroll(11)->items()->sole()->advance_recovery);
    }

    public function test_hr_can_change_the_cut_but_not_past_what_is_owed(): void
    {
        $this->give();
        $run = $this->runPayroll(10);
        $item = $run->items()->sole();

        $update = fn ($amount) => $this->patch(route('payroll-runs.items.update', [$run, $item]), [
            'absence_days' => 0, 'absence_deduction' => 0, 'advance_recovery' => $amount, 'paid_from_account_id' => $this->cash->id,
        ]);

        $update(6000)->assertSessionHasErrors('advance_recovery');
        $update(3500)->assertSessionHasNoErrors();
        $this->assertEquals(8500, $item->fresh()->net_amount);

        $this->patch(route('payroll-runs.approve', $run))->assertSessionHasNoErrors();
        $this->assertEquals(1500, SalaryAdvance::outstandingFor($this->rahima->id));
        $this->get(route('payroll-runs.items.payslip', $item))->assertOk()->assertSee('Advance still owed')->assertSee('1,500.00');
    }

    public function test_two_advances_are_paid_back_oldest_first(): void
    {
        $this->give(['amount' => 1000, 'installment' => null]);
        $this->give(['amount' => 3000, 'installment' => 1000, 'advance_date' => '2026-10-15']);

        $run = $this->runPayroll(10);
        $this->assertEquals(2000, $run->items()->sole()->advance_recovery);
        $this->patch(route('payroll-runs.approve', $run))->assertSessionHasNoErrors();

        [$first, $second] = SalaryAdvance::orderBy('id')->get();
        $this->assertTrue($first->isSettled());
        $this->assertEquals(2000, $second->balance());
    }
}
