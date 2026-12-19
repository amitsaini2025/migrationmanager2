<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * TR sheet multi-select of pending Skill Assessment, Medical, and AFP items.
     */
    public function up(): void
    {
        if (! Schema::hasTable('client_matter_references')) {
            return;
        }

        if (! Schema::hasColumn('client_matter_references', 'need_to_update')) {
            Schema::table('client_matter_references', function (Blueprint $table) {
                $table->json('need_to_update')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('client_matter_references')
            && Schema::hasColumn('client_matter_references', 'need_to_update')) {
            Schema::table('client_matter_references', function (Blueprint $table) {
                $table->dropColumn('need_to_update');
            });
        }
    }
};
