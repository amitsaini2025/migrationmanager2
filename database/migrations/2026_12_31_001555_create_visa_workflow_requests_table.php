<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('visa_workflow_requests')) {
            return;
        }

        Schema::create('visa_workflow_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->index();
            $table->unsignedBigInteger('client_matter_id')->index();
            $table->string('stage_name');
            $table->string('status', 30)->default('Open')->index();
            $table->string('from_party', 80);
            $table->string('request_type', 80)->default('Further information');
            $table->string('request_ref')->nullable();
            $table->date('received_date')->nullable();
            $table->date('due_date')->nullable();
            $table->string('extension', 20)->default('None');
            $table->date('new_due_date')->nullable();
            $table->date('responded_date')->nullable();
            $table->json('checks')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visa_workflow_requests');
    }
};
