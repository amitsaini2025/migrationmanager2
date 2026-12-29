<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('client_matters') || Schema::hasColumn('client_matters', 'eoi_workflow_data')) {
            return;
        }

        Schema::table('client_matters', function (Blueprint $table) {
            $table->json('eoi_workflow_data')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('client_matters') || ! Schema::hasColumn('client_matters', 'eoi_workflow_data')) {
            return;
        }

        Schema::table('client_matters', function (Blueprint $table) {
            $table->dropColumn('eoi_workflow_data');
        });
    }
};
