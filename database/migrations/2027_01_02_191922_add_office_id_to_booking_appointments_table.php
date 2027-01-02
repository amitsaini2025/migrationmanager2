<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Booking rows belong to one branch. Location remains the public booking hint.
     */
    public function up(): void
    {
        if (! Schema::hasTable('booking_appointments')) {
            return;
        }

        Schema::table('booking_appointments', function (Blueprint $table) {
            if (! Schema::hasColumn('booking_appointments', 'office_id')) {
                $table->unsignedInteger('office_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('booking_appointments') || ! Schema::hasColumn('booking_appointments', 'office_id')) {
            return;
        }

        Schema::table('booking_appointments', function (Blueprint $table) {
            $table->dropColumn('office_id');
        });
    }
};
