<?php

use App\Support\EoiRoiWorkflowStages;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Replace only the EOI /ROI workflow stages with the approved HTML list.
     * Other workflows keep their own stages.
     */
    public function up(): void
    {
        EoiRoiWorkflowStages::apply();
    }

    /**
     * Stage replacement is a one-way data change.
     */
    public function down(): void
    {
        // Old EOI stage rows are not restored automatically.
    }
};
