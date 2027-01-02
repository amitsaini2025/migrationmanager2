<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-branch counters for invoice and receipt numbers.
     */
    public function up(): void
    {
        if (Schema::hasTable('branch_document_sequences')) {
            return;
        }

        Schema::create('branch_document_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('office_id');
            $table->string('document_kind', 16);
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['office_id', 'document_kind'], 'branch_document_sequences_office_kind_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_document_sequences');
    }
};
