<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each branch owns its teams. Recreate the catalogue if it is missing.
     */
    public function up(): void
    {
        if (! Schema::hasTable('teams')) {
            Schema::create('teams', function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->string('color')->nullable();
                $table->unsignedInteger('office_id')->nullable()->index();
                $table->timestamps();
            });

            return;
        }

        Schema::table('teams', function (Blueprint $table) {
            if (! Schema::hasColumn('teams', 'office_id')) {
                $table->unsignedInteger('office_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('teams') || ! Schema::hasColumn('teams', 'office_id')) {
            return;
        }

        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn('office_id');
        });
    }
};
