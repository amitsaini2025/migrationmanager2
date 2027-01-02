<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Booking consultants belong to one branch.
     */
    public function up(): void
    {
        if (! Schema::hasTable('appointment_consultants')) {
            return;
        }

        Schema::table('appointment_consultants', function (Blueprint $table) {
            if (! Schema::hasColumn('appointment_consultants', 'office_id')) {
                $table->unsignedInteger('office_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('appointment_consultants') || ! Schema::hasColumn('appointment_consultants', 'office_id')) {
            return;
        }

        Schema::table('appointment_consultants', function (Blueprint $table) {
            $table->dropColumn('office_id');
        });
    }
};
