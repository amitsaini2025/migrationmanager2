<?php

use App\Support\VisaApplicationWorkflowStages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Point skilled visa matter types at Visa Application for new client files only.
     * Existing client_matters rows are not changed.
     */
    public function up(): void
    {
        if (! Schema::hasTable('workflows') || ! Schema::hasTable('matters') || ! Schema::hasColumn('matters', 'workflow_id')) {
            return;
        }

        $workflowId = DB::table('workflows')
            ->whereRaw('LOWER(TRIM(name)) = ?', ['visa application'])
            ->value('id');

        if (! $workflowId) {
            return;
        }

        DB::table('matters')
            ->whereIn('title', VisaApplicationWorkflowStages::skilledVisaMatterTitles())
            ->where(function ($query) use ($workflowId) {
                $query->whereNull('workflow_id')
                    ->orWhere('workflow_id', $workflowId);
            })
            ->update([
                'workflow_id' => $workflowId,
                'updated_at' => now(),
            ]);
    }

    /**
     * Matter-type workflow assignment is a one-way data change.
     */
    public function down(): void
    {
        // Skilled visa matter types keep Visa Application unless changed in Matter List.
    }
};
