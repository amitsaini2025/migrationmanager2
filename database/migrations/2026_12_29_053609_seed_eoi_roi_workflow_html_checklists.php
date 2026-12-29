<?php

use App\Support\EoiRoiWorkflowStages;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Seed HTML checklist items onto the EOI /ROI workflow only.
     */
    public function up(): void
    {
        EoiRoiWorkflowStages::applyHtmlChecklists();
    }

    /**
     * Checklist seeding is a one-way data change.
     */
    public function down(): void
    {
        // EOI checklist templates and matter copies are not removed automatically.
    }
};
