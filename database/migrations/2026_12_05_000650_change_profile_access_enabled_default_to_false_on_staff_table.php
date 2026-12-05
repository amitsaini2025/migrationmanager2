<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * New staff rows default to profile access off.
     * Existing staff rows are left as saved.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('staff', 'profile_access_enabled')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE staff ALTER COLUMN profile_access_enabled SET DEFAULT false');
        } elseif ($driver === 'mysql') {
            DB::statement('ALTER TABLE staff MODIFY profile_access_enabled TINYINT(1) NOT NULL DEFAULT 0');
        }
    }

    /**
     * Restore the previous default. Does not rewrite existing rows.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('staff', 'profile_access_enabled')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE staff ALTER COLUMN profile_access_enabled SET DEFAULT true');
        } elseif ($driver === 'mysql') {
            DB::statement('ALTER TABLE staff MODIFY profile_access_enabled TINYINT(1) NOT NULL DEFAULT 1');
        }
    }
};
