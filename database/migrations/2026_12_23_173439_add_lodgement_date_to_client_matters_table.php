<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Keep the Application Lodged date on the matter after later stage moves.
     */
    public function up(): void
    {
        if (! Schema::hasTable('client_matters')) {
            return;
        }

        if (! Schema::hasColumn('client_matters', 'lodgement_date')) {
            Schema::table('client_matters', function (Blueprint $table) {
                $table->timestamp('lodgement_date')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('client_matters')
            && Schema::hasColumn('client_matters', 'lodgement_date')) {
            Schema::table('client_matters', function (Blueprint $table) {
                $table->dropColumn('lodgement_date');
            });
        }
    }
};
