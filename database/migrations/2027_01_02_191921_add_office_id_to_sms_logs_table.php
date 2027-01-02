<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SMS logs belong to the sending branch.
     */
    public function up(): void
    {
        if (! Schema::hasTable('sms_logs')) {
            return;
        }

        Schema::table('sms_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('sms_logs', 'office_id')) {
                $table->unsignedInteger('office_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sms_logs') || ! Schema::hasColumn('sms_logs', 'office_id')) {
            return;
        }

        Schema::table('sms_logs', function (Blueprint $table) {
            $table->dropColumn('office_id');
        });
    }
};
