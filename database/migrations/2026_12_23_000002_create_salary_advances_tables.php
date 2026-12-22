<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Salary advances: money paid to an employee ahead of salary, recovered
 * from later payroll runs in monthly installments.
 *
 * Accounts: giving an advance is Dr Employee Advance / Cr Cash-Bank; a
 * payroll run's recovery credits Employee Advance (see
 * PayrollRun::approveAndPost()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_advances', function (Blueprint $table) {
            $table->id();
            $table->string('advance_no')->unique();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            $table->date('advance_date');
            $table->decimal('amount', 12, 2);
            // Cut from each salary; null = all of it from the first salary.
            $table->decimal('installment', 12, 2)->nullable();
            // First payroll month it is cut from.
            $table->unsignedTinyInteger('start_month');
            $table->unsignedSmallInteger('start_year');
            $table->foreignId('paid_from_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('ledger_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('salary_advance_recoveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_advance_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_run_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });

        if (! DB::table('ledger_accounts')->where('code', 'employee_advance')->exists()) {
            DB::table('ledger_accounts')->insert([
                'code' => 'employee_advance', 'name' => 'Employee Advance', 'group' => 'party', 'nature' => 'debit',
                'is_system' => true, 'is_cash' => false, 'status' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_advance_recoveries');
        Schema::dropIfExists('salary_advances');
    }
};
