<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class ClientQualification extends Model
{
    protected $table = 'client_qualifications';

    protected $fillable = [
        'admin_id',
        'client_id',
        'level',
        'name',
        'qual_college_name',
        'qual_campus',
        'country',
        'qual_state',
        'start_date',
        'finish_date',
        'relevant_qualification',
    ];

    /**
     * Many older records have no finish date, so only a future date counts as unfinished.
     */
    public static function isFinished(object $qualification, ?CarbonInterface $on = null): bool
    {
        $finish = $qualification->finish_date ?? null;
        if (blank($finish)) {
            return true;
        }

        return rescue(fn () => ! Carbon::parse($finish)->startOfDay()->gt(($on ?? Carbon::today())->copy()->startOfDay()), true, false);
    }
}
