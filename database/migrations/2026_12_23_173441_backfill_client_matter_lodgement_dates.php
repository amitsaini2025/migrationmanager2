<?php

use App\Support\VisaSheetLodgement;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Copy existing Application Lodged log dates onto matters that do not have one yet.
     */
    public function up(): void
    {
        VisaSheetLodgement::backfillStoredDates();
    }

    /**
     * Stored dates stay in place. The schema migration drops the column if rolled back.
     */
    public function down(): void
    {
        //
    }
};
