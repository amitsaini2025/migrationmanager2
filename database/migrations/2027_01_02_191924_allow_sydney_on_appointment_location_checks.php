<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sydney booking needs the same location hint used by Melbourne and Adelaide.
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $this->replaceLocationCheck('appointment_consultants', 'appointment_consultants_location_check');
        $this->replaceLocationCheck('booking_appointments', 'booking_appointments_location_check');
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $this->replaceLocationCheck(
            'appointment_consultants',
            'appointment_consultants_location_check',
            ['melbourne', 'adelaide']
        );
        $this->replaceLocationCheck(
            'booking_appointments',
            'booking_appointments_location_check',
            ['melbourne', 'adelaide']
        );
    }

    /**
     * @param  list<string>  $locations
     */
    private function replaceLocationCheck(string $table, string $constraint, array $locations = ['melbourne', 'adelaide', 'sydney']): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'location')) {
            return;
        }

        DB::statement('ALTER TABLE '.$table.' DROP CONSTRAINT IF EXISTS '.$constraint);

        $allowed = implode(', ', array_map(
            fn (string $location) => "'".$location."'",
            $locations
        ));

        DB::statement(
            'ALTER TABLE '.$table.' ADD CONSTRAINT '.$constraint.' CHECK (location::text = ANY (ARRAY['.$allowed.']))'
        );
    }
};
