<?php

use App\Support\VisaApplicationWorkflowStages;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Replace only the Visa Application workflow stages with the approved HTML list.
     * Other workflows keep their own stages.
     */
    public function up(): void
    {
        VisaApplicationWorkflowStages::apply();
    }

    /**
     * Stage replacement is a one-way data change.
     */
    public function down(): void
    {
        // Old Visa Application stage rows are not restored automatically.
    }
};
