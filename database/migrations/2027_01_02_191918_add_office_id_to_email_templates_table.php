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
        if (! Schema::hasTable('email_templates')) {
            return;
        }

        Schema::table('email_templates', function (Blueprint $table) {
            if (! Schema::hasColumn('email_templates', 'office_id')) {
                $table->unsignedInteger('office_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('email_templates') || ! Schema::hasColumn('email_templates', 'office_id')) {
            return;
        }

        Schema::table('email_templates', function (Blueprint $table) {
            $table->dropColumn('office_id');
        });
    }
};
