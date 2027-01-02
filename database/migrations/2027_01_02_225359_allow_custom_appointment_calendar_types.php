<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each branch can create its own calendar types.
     */
    public function up(): void
    {
        if (! Schema::hasTable('appointment_consultants') || ! Schema::hasColumn('appointment_consultants', 'calendar_type')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            $constraints = DB::select("
                SELECT conname as constraint_name
                FROM pg_constraint
                WHERE conrelid = 'appointment_consultants'::regclass
                AND contype = 'c'
                AND pg_get_constraintdef(oid) LIKE '%calendar_type%'
            ");

            foreach ($constraints as $constraint) {
                DB::statement('ALTER TABLE appointment_consultants DROP CONSTRAINT IF EXISTS '.$constraint->constraint_name);
            }

            DB::statement('ALTER TABLE appointment_consultants ALTER COLUMN calendar_type TYPE VARCHAR(64)');

            return;
        }

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE appointment_consultants MODIFY COLUMN calendar_type VARCHAR(64) NOT NULL');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('appointment_consultants') || ! Schema::hasColumn('appointment_consultants', 'calendar_type')) {
            return;
        }

        $allowed = "'paid', 'jrp', 'education', 'tourist', 'adelaide', 'adelaide_education', 'ajay', 'kunal', 'arun'";
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE appointment_consultants DROP CONSTRAINT IF EXISTS appointment_consultants_calendar_type_check');
            DB::statement("ALTER TABLE appointment_consultants ADD CONSTRAINT appointment_consultants_calendar_type_check CHECK (calendar_type IN ({$allowed}))");

            return;
        }

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE appointment_consultants MODIFY COLUMN calendar_type ENUM({$allowed})");
        }
    }
};
