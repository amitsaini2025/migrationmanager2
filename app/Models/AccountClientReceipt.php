<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Kyslik\ColumnSortable\Sortable;

class AccountClientReceipt extends Authenticatable
{
    use Notifiable;
    use Sortable;

    /**
     * Reversed fee transfers stay in the ledger for balance and void history.
     * The All Clients Receipt List opts into this so those rows are not listed.
     */
    public function scopeExcludingVoidedFeeTransfers(Builder $query): Builder
    {
        return $query->where(function ($inner) {
            $inner->whereNull('void_fee_transfer')
                ->orWhere('void_fee_transfer', 0);
        });
    }
}
