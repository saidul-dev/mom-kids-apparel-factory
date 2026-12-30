<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LedgerAccount;
use App\Models\SalaryAdvance;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

/**
 * Salary advance register. Giving an advance pays it out (Dr Employee
 * Advance / Cr Cash-Bank); each payroll run from its start month then cuts
 * the installment until it is paid back (see PayrollRun).
 */
class SalaryAdvanceController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            // Everyone's pay — HR-level, like Payroll Runs.
            new Middleware('permission:hrm.edit|hrm.approve', only: ['index', 'show']),
            new Middleware('permission:hrm.create', only: ['create', 'store']),
        ];
    }

    public function index(Request $request)
    {
        $status = in_array($request->get('status'), ['open', 'settled'], true) ? $request->get('status') : null;

        $advances = SalaryAdvance::with(['employee', 'paidFromAccount'])
            ->withSum('recoveries', 'amount')
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->employee_id))
            ->when($status === 'open', fn ($q) => $q->whereRaw('amount > (select coalesce(sum(amount), 0) from salary_advance_recoveries where salary_advance_id = salary_advances.id)'))
            ->when($status === 'settled', fn ($q) => $q->whereRaw('amount <= (select coalesce(sum(amount), 0) from salary_advance_recoveries where salary_advance_id = salary_advances.id)'))
            ->latest('advance_date')->latest('id')
            ->paginate(20)
            ->withQueryString();

        $outstanding = (float) SalaryAdvance::sum('amount') - (float) DB::table('salary_advance_recoveries')->sum('amount');

        return view('admin.salary-advances.index', [
            'advances' => $advances,
            'status' => $status,
            'employees' => Employee::orderBy('name')->get(['id', 'name']),
            'outstanding' => round($outstanding, 2),
        ]);
    }

    public function create(Request $request)
    {
        $employees = Employee::where('employment_status', 'active')->orderBy('name')->get(['id', 'name', 'site_id']);

        return view('admin.salary-advances.create', [
            'employees' => $employees,
            'owed' => $employees->mapWithKeys(fn ($e) => [$e->id => SalaryAdvance::outstandingFor($e->id)]),
            'accounts' => LedgerAccount::where('group', 'cash_bank')->where('status', true)->orderBy('name')->get(),
            'nextNo' => SalaryAdvance::nextNumber(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'advance_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'installment' => ['nullable', 'numeric', 'min:1', 'lte:amount'],
            'start_month' => ['required', 'date_format:Y-m'],
            'paid_from_account_id' => ['required', 'integer', 'exists:ledger_accounts,id'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'installment.lte' => 'The monthly cut can\'t be more than the advance.',
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);
        $paidFrom = LedgerAccount::where('group', 'cash_bank')->findOrFail($validated['paid_from_account_id']);
        // "!" starts from the 1st: without it the day is today's, and on the
        // 31st "2026-11" would roll over into December.
        $start = Carbon::createFromFormat('!Y-m', $validated['start_month']);

        $advance = SalaryAdvance::give(
            $employee,
            $validated['advance_date'],
            (float) $validated['amount'],
            isset($validated['installment']) ? (float) $validated['installment'] : null,
            $start,
            $paidFrom,
            $validated['note'] ?? null,
        );

        return redirect()->route('salary-advances.show', $advance)
            ->with('success', "Advance {$advance->advance_no} of ".number_format($advance->amount, 2)." given to {$employee->name}.");
    }

    public function show(SalaryAdvance $salaryAdvance)
    {
        $salaryAdvance->load(['employee', 'paidFromAccount', 'creator', 'ledgerTransaction', 'recoveries.payrollRunItem.payrollRun']);

        return view('admin.salary-advances.show', ['advance' => $salaryAdvance]);
    }
}
