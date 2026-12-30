<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('visa_workflow_tasks')) {
            return;
        }

        Schema::create('visa_workflow_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->index();
            $table->unsignedBigInteger('client_matter_id')->index();
            $table->string('title');
            $table->string('task_type', 50)->default('Task');
            $table->date('due_date')->nullable();
            $table->unsignedBigInteger('officer_staff_id')->nullable()->index();
            $table->boolean('is_done')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visa_workflow_tasks');
    }
};
