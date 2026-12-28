<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('client_eoi_references') || Schema::hasColumn('client_eoi_references', 'verification_hash')) {
            return;
        }

        Schema::table('client_eoi_references', function (Blueprint $table) {
            $table->string('verification_hash', 64)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('client_eoi_references') || ! Schema::hasColumn('client_eoi_references', 'verification_hash')) {
            return;
        }

        Schema::table('client_eoi_references', function (Blueprint $table) {
            $table->dropColumn('verification_hash');
        });
    }
};
