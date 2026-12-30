<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('client_matters') || Schema::hasColumn('client_matters', 'visa_workflow_data')) {
            return;
        }

        Schema::table('client_matters', function (Blueprint $table) {
            $table->json('visa_workflow_data')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('client_matters') || ! Schema::hasColumn('client_matters', 'visa_workflow_data')) {
            return;
        }

        Schema::table('client_matters', function (Blueprint $table) {
            $table->dropColumn('visa_workflow_data');
        });
    }
};
