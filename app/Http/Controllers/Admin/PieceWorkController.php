<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LedgerAccount;
use App\Models\PayrollRun;
use App\Models\ProductionPieceWork;
use App\Models\SalaryAdvance;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * Piece work sheet: who did how many pieces of what, and what they
 * earned, for a day (today by default) or any date range. Entries are made
 * on the production page. A worker can be paid from here: the money is a
 * salary advance that the month's payroll cuts from their piece earnings.
 */
class PieceWorkController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:hrm.edit|hrm.approve', only: ['index']),
            // Same as giving a salary advance.
            new Middleware('permission:hrm.create', only: ['pay']),
        ];
    }

    public function index(Request $request)
    {
        $from = $request->date('from')?->toDateString() ?? today()->toDateString();
        $to = $request->date('to')?->toDateString() ?? $from;
        $employeeId = $request->filled('employee_id') ? $request->integer('employee_id') : null;

        $works = ProductionPieceWork::with([
            'employee', 'productionOrder.product', 'productionOrder.productVariant.attributeValues',
        ])
            ->whereDate('entry_date', '>=', $from)
            ->whereDate('entry_date', '<=', $to)
            ->when($employeeId, fn ($q) => $q->where('employee_id', $employeeId))
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->get();

        // Paid to piece-rate workers in the same dates (advances on salary).
        $payments = SalaryAdvance::with('employee')
            ->whereDate('advance_date', '>=', $from)
            ->whereDate('advance_date', '<=', $to)
            ->whereHas('employee', fn ($q) => $q->pieceRateWorkers())
            ->when($employeeId, fn ($q) => $q->where('employee_id', $employeeId))
            ->get();

        $byEmployee = $works->groupBy('employee_id')->map(fn ($rows) => $rows->first()->employee)
            ->union($payments->groupBy('employee_id')->map(fn ($rows) => $rows->first()->employee))
            ->map(function (Employee $employee) use ($works, $payments) {
                $own = $works->where('employee_id', $employee->id);
                $amount = round($own->sum(fn ($w) => (float) $w->amount), 2);
                $paidRows = $payments->where('employee_id', $employee->id)->sortByDesc('advance_date');
                $paid = round($paidRows->sum(fn ($p) => (float) $p->amount), 2);

                return [
                    'employee' => $employee,
                    'pcs' => $own->sum(fn ($w) => (float) $w->quantity),
                    'amount' => $amount,
                    'paid' => $paid,
                    'balance' => round($amount - $paid, 2),
                    'payments' => $paidRows->map(fn (SalaryAdvance $p) => [
                        'no' => $p->advance_no,
                        'date' => $p->advance_date->format('d M, Y'),
                        'amount' => number_format((float) $p->amount, 2),
                        'url' => route('salary-advances.show', $p),
                    ])->values()->all(),
                ];
            })->sortBy(fn ($r) => $r['employee']->name)->values();

        $accounts = LedgerAccount::where('group', 'cash_bank')->where('status', true)
            ->orderByRaw("code = 'cash_in_hand' desc")->orderBy('name')->get();

        $employees = Employee::pieceRateWorkers()->orderBy('name')->get(['id', 'name']);

        return view('admin.piece-works.index', compact('works', 'byEmployee', 'employees', 'from', 'to', 'employeeId', 'accounts'));
    }

    /**
     * Pay a piece-rate worker ahead of payroll. It is a salary advance
     * starting in the payment's month with no installment, so that month's
     * payroll cuts it in full from what the pieces earned.
     */
    public function pay(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'ledger_account_id' => ['required', 'integer'],
            'payment_date' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $employee = Employee::pieceRateWorkers()->find($validated['employee_id']);

        if (! $employee) {
            return back()->withErrors(['employee_id' => 'Only active piece-rate workers can be paid here.'])->withInput();
        }

        $account = LedgerAccount::where('group', 'cash_bank')->where('status', true)->find($validated['ledger_account_id']);

        if (! $account) {
            return back()->withErrors(['ledger_account_id' => 'Choose the cash or bank account it is paid from.'])->withInput();
        }

        $date = Carbon::parse($validated['payment_date']);
        $start = $date->copy()->startOfMonth();

        // That month's payroll is already approved: cut it from the next
        // month that is still open.
        while (PayrollRun::where('site_id', $employee->site_id)->where('month', $start->month)->where('year', $start->year)
            ->where('status', '!=', 'draft')->exists()) {
            $start->addMonthNoOverflow();
        }

        $advance = SalaryAdvance::give(
            $employee,
            $date->toDateString(),
            (float) $validated['amount'],
            null,
            $start,
            $account,
            $validated['note'] ?? 'Paid against piece work',
        );

        $message = number_format($advance->amount, 2)." paid to {$employee->name} ({$advance->advance_no}) — cut from ".$start->format('F Y').' payroll';
        if (! $start->isSameMonth($date)) {
            $message .= ' ('.$date->format('F Y').' payroll is already approved)';
        }

        return back()->with('success', $message.'.');
    }
}
