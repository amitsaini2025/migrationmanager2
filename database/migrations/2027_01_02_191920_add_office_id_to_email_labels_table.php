<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Null office_id stays a shared system label. A branch label stores that branch.
     */
    public function up(): void
    {
        if (! Schema::hasTable('email_labels')) {
            return;
        }

        Schema::table('email_labels', function (Blueprint $table) {
            if (! Schema::hasColumn('email_labels', 'office_id')) {
                $table->unsignedInteger('office_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('email_labels') || ! Schema::hasColumn('email_labels', 'office_id')) {
            return;
        }

        Schema::table('email_labels', function (Blueprint $table) {
            $table->dropColumn('office_id');
        });
    }
};
