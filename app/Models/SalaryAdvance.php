<?php

namespace App\Models;

use App\Services\LedgerService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Money paid to an employee ahead of salary. Each payroll run from
 * start_month/start_year cuts `installment` (or the whole balance when it is
 * blank) until it is paid back; what each run cut is a SalaryAdvanceRecovery.
 */
class SalaryAdvance extends Model
{
    protected $fillable = [
        'advance_no',
        'employee_id',
        'site_id',
        'advance_date',
        'amount',
        'installment',
        'start_month',
        'start_year',
        'paid_from_account_id',
        'ledger_transaction_id',
        'note',
        'created_by',
    ];

    protected $casts = [
        'advance_date' => 'date',
        'amount' => 'decimal:2',
        'installment' => 'decimal:2',
    ];

    /**
     * Pay an advance out (Dr Employee Advance / Cr the cash-bank account);
     * payroll from $start then cuts $installment a month, or the whole
     * balance when it is null.
     */
    public static function give(Employee $employee, string $date, float $amount, ?float $installment, Carbon $start, LedgerAccount $paidFrom, ?string $note = null): self
    {
        return DB::transaction(function () use ($employee, $date, $amount, $installment, $start, $paidFrom, $note) {
            $advance = static::create([
                'advance_no' => static::nextNumber(),
                'employee_id' => $employee->id,
                'site_id' => $employee->site_id,
                'advance_date' => $date,
                'amount' => $amount,
                'installment' => $installment,
                'start_month' => $start->month,
                'start_year' => $start->year,
                'paid_from_account_id' => $paidFrom->id,
                'note' => $note,
                'created_by' => Auth::id(),
            ]);

            $transaction = LedgerService::post([
                'type' => 'salary_advance',
                'date' => $date,
                'site_id' => $employee->site_id,
                'narration' => "Salary advance to {$employee->name} ({$advance->advance_no})",
                'reference' => $advance,
                'created_by' => Auth::id(),
                'lines' => [
                    ['account' => LedgerAccount::where('code', 'employee_advance')->firstOrFail(), 'debit' => $amount],
                    ['account' => $paidFrom, 'credit' => $amount],
                ],
            ]);

            $advance->update(['ledger_transaction_id' => $transaction->id]);

            static::refreshDraftCut($advance);

            return $advance;
        });
    }

    /**
     * A draft payroll for the advance's first month was made before the
     * advance: put the new cut on the employee's line there, so the draft
     * shows it without being made again.
     */
    protected static function refreshDraftCut(self $advance): void
    {
        $run = PayrollRun::where('site_id', $advance->site_id)
            ->where('month', $advance->start_month)
            ->where('year', $advance->start_year)
            ->where('status', 'draft')
            ->first();

        $item = $run?->items()->where('employee_id', $advance->employee_id)->first();

        if (! $item) {
            return;
        }

        $item->advance_recovery = min(
            static::dueFor($advance->employee_id, $run->month, $run->year),
            max($item->earnedAmount(), 0)
        );
        $item->recomputeNet();
        $item->save();

        $run->update(['total_amount' => $run->items()->sum('net_amount')]);
    }

    public static function nextNumber(): string
    {
        $last = static::max('id') ?? 0;

        return 'ADV-'.str_pad((string) ($last + 1), 5, '0', STR_PAD_LEFT);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function paidFromAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'paid_from_account_id');
    }

    public function ledgerTransaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recoveries(): HasMany
    {
        return $this->hasMany(SalaryAdvanceRecovery::class);
    }

    public function recovered(): float
    {
        return round((float) ($this->recoveries_sum_amount ?? $this->recoveries()->sum('amount')), 2);
    }

    public function balance(): float
    {
        return max(round((float) $this->amount - $this->recovered(), 2), 0);
    }

    public function isSettled(): bool
    {
        return $this->balance() <= 0;
    }

    public function startLabel(): string
    {
        return Carbon::create($this->start_year, $this->start_month, 1)->format('F Y');
    }

    /**
     * Whether the payroll month has reached this advance's first cut.
     */
    public function startsBy(int $month, int $year): bool
    {
        return $this->start_year * 12 + $this->start_month <= $year * 12 + $month;
    }

    /**
     * What one salary should cut: the installment, never more than is owed.
     */
    public function dueInstallment(): float
    {
        $balance = $this->balance();

        return $this->installment ? min((float) $this->installment, $balance) : $balance;
    }

    public function scopeForEmployee(Builder $query, int $employeeId): Builder
    {
        return $query->where('employee_id', $employeeId)->withSum('recoveries', 'amount');
    }

    /**
     * The employee's advances still owed, oldest first.
     */
    public static function openFor(int $employeeId): Collection
    {
        return static::forEmployee($employeeId)->orderBy('advance_date')->orderBy('id')->get()
            ->filter(fn (self $a) => ! $a->isSettled())->values();
    }

    public static function outstandingFor(int $employeeId): float
    {
        return round(static::openFor($employeeId)->sum(fn (self $a) => $a->balance()), 2);
    }

    /**
     * Installments due in a payroll month across all the employee's advances.
     */
    public static function dueFor(int $employeeId, int $month, int $year): float
    {
        return round(static::openFor($employeeId)
            ->filter(fn (self $a) => $a->startsBy($month, $year))
            ->sum(fn (self $a) => $a->dueInstallment()), 2);
    }
}
