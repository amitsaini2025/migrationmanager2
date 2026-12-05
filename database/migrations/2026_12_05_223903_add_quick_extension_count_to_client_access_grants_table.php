<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How many times this quick grant has already been extended from the last minute.
     * Existing grants start at 0, so they can still be extended.
     */
    public function up(): void
    {
        if (! Schema::hasTable('client_access_grants') || Schema::hasColumn('client_access_grants', 'quick_extension_count')) {
            return;
        }

        Schema::table('client_access_grants', function (Blueprint $table) {
            $table->unsignedTinyInteger('quick_extension_count')->default(0)->after('ends_at');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('client_access_grants') || ! Schema::hasColumn('client_access_grants', 'quick_extension_count')) {
            return;
        }

        Schema::table('client_access_grants', function (Blueprint $table) {
            $table->dropColumn('quick_extension_count');
        });
    }
};
