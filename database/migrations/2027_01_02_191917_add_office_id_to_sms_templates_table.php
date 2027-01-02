<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Null office_id stays a shared starting catalogue. A branch copy stores that branch.
     */
    public function up(): void
    {
        if (! Schema::hasTable('sms_templates')) {
            return;
        }

        Schema::table('sms_templates', function (Blueprint $table) {
            if (! Schema::hasColumn('sms_templates', 'office_id')) {
                $table->unsignedInteger('office_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sms_templates') || ! Schema::hasColumn('sms_templates', 'office_id')) {
            return;
        }

        Schema::table('sms_templates', function (Blueprint $table) {
            $table->dropColumn('office_id');
        });
    }
};
