<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Current teams, mailboxes, and Melbourne booking rows stay with Melbourne.
     * Adelaide booking rows move to Adelaide. Templates stay a shared catalogue.
     */
    public function up(): void
    {
        if (! Schema::hasTable('branches')) {
            return;
        }

        $melbourneId = $this->officeIdByName('MELBOURNE');
        if (! $melbourneId) {
            return;
        }

        $adelaideId = $this->officeIdByName('ADELAIDE');

        $this->backfillNullOffice('teams', $melbourneId);
        $this->backfillNullOffice('emails', $melbourneId);
        $this->backfillBookingTable('booking_appointments', $melbourneId, $adelaideId);
        $this->backfillBookingTable('appointment_consultants', $melbourneId, $adelaideId);
    }

    public function down(): void
    {
        // Data backfill is not reversed.
    }

    private function officeIdByName(string $officeName): ?int
    {
        $id = DB::table('branches')
            ->whereRaw('UPPER(office_name) = ?', [$officeName])
            ->orderBy('id')
            ->value('id');

        return $id ? (int) $id : null;
    }

    private function backfillNullOffice(string $table, int $melbourneId): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'office_id')) {
            return;
        }

        DB::table($table)
            ->whereNull('office_id')
            ->update(['office_id' => $melbourneId]);
    }

    private function backfillBookingTable(string $table, int $melbourneId, ?int $adelaideId): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'office_id')) {
            return;
        }

        if ($adelaideId && Schema::hasColumn($table, 'location')) {
            DB::table($table)
                ->whereNull('office_id')
                ->whereRaw('LOWER(location) = ?', ['adelaide'])
                ->update(['office_id' => $adelaideId]);
        }

        DB::table($table)
            ->whereNull('office_id')
            ->update(['office_id' => $melbourneId]);
    }
};
