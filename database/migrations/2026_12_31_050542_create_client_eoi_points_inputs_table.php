<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('client_eoi_points_inputs')) {
            return;
        }

        Schema::create('client_eoi_points_inputs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->unique();
            $table->date('skilled_from')->nullable();
            $table->string('partner_applying', 3)->nullable();
            $table->string('partner_qualification', 30)->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_eoi_points_inputs');
    }
};
