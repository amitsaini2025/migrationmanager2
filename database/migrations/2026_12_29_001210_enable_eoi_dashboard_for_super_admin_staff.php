<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Super Admin staff get EOI Dashboard access by default.
     */
    public function up(): void
    {
        if (! Schema::hasTable('staff') || ! Schema::hasColumn('staff', 'eoi_dashboard_enabled')) {
            return;
        }

        DB::table('staff')
            ->where('role', 1)
            ->update(['eoi_dashboard_enabled' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('staff') || ! Schema::hasColumn('staff', 'eoi_dashboard_enabled')) {
            return;
        }

        DB::table('staff')
            ->where('role', 1)
            ->update(['eoi_dashboard_enabled' => false]);
    }
};
