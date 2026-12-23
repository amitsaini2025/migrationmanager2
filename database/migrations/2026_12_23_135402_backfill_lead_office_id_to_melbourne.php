<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Current leads stay with Melbourne. Clients keep branch on matters.
     */
    public function up(): void
    {
        if (! Schema::hasTable('admins') || ! Schema::hasColumn('admins', 'office_id') || ! Schema::hasTable('branches')) {
            return;
        }

        $melbourneId = DB::table('branches')
            ->whereRaw('UPPER(office_name) = ?', ['MELBOURNE'])
            ->orderBy('id')
            ->value('id');

        if (! $melbourneId) {
            return;
        }

        DB::table('admins')
            ->where('type', 'lead')
            ->whereNull('office_id')
            ->update(['office_id' => $melbourneId]);
    }

    public function down(): void
    {
        // Data backfill is not reversed.
    }
};
