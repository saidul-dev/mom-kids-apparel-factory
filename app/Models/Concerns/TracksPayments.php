<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A bill (sales order, purchase) that money is put against: what is paid,
 * what is still due, and whether it is paid, part paid or unpaid.
 */
trait TracksPayments
{
    /** The payments put against this bill. */
    abstract public function settlements(): HasMany;

    public function paidAmount(): float
    {
        $paid = $this->relationLoaded('settlements')
            ? $this->settlements->sum('amount')
            : $this->settlements()->sum('amount');

        return round((float) $paid, 2);
    }

    public function dueAmount(): float
    {
        return max(round((float) $this->total - $this->paidAmount(), 2), 0);
    }

    /** paid, partial or due. */
    public function paymentStatus(): string
    {
        $paid = $this->paidAmount();

        return match (true) {
            $paid <= 0 => 'due',
            $paid + 0.004 >= (float) $this->total => 'paid',
            default => 'partial',
        };
    }
}
