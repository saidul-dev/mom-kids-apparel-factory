<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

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
        return \Carbon\Carbon::create($this->start_year, $this->start_month, 1)->format('F Y');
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
