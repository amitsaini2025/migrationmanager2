<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Restore the EOI sheet pin column when earlier migrations were recorded
     * without adding it to client_eoi_references.
     */
    public function up(): void
    {
        if (! Schema::hasTable('client_eoi_references') || Schema::hasColumn('client_eoi_references', 'is_pinned')) {
            return;
        }

        Schema::table('client_eoi_references', function (Blueprint $table) {
            $table->boolean('is_pinned')->default(false)->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('client_eoi_references') || ! Schema::hasColumn('client_eoi_references', 'is_pinned')) {
            return;
        }

        Schema::table('client_eoi_references', function (Blueprint $table) {
            $table->dropColumn('is_pinned');
        });
    }
};
