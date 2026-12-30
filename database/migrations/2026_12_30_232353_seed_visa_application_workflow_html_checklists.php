<?php

use App\Support\VisaApplicationWorkflowStages;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Seed HTML checklist items onto the Visa Application workflow only.
     */
    public function up(): void
    {
        VisaApplicationWorkflowStages::applyHtmlChecklists();
    }

    /**
     * Checklist seeding is a one-way data change.
     */
    public function down(): void
    {
        // Visa Application checklist templates and skilled-visa matter copies are not removed automatically.
    }
};
