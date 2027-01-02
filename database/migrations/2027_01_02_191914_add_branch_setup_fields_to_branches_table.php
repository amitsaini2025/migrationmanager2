<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Invoice header, SMS sender, and Hubdoc destination for each branch.
     */
    public function up(): void
    {
        if (! Schema::hasTable('branches')) {
            return;
        }

        Schema::table('branches', function (Blueprint $table) {
            if (! Schema::hasColumn('branches', 'invoice_legal_name')) {
                $table->string('invoice_legal_name')->nullable();
            }
            if (! Schema::hasColumn('branches', 'invoice_abn')) {
                $table->string('invoice_abn', 32)->nullable();
            }
            if (! Schema::hasColumn('branches', 'invoice_email')) {
                $table->string('invoice_email')->nullable();
            }
            if (! Schema::hasColumn('branches', 'invoice_phone')) {
                $table->string('invoice_phone', 64)->nullable();
            }
            if (! Schema::hasColumn('branches', 'invoice_logo_path')) {
                $table->string('invoice_logo_path', 500)->nullable();
            }
            if (! Schema::hasColumn('branches', 'sms_sender_id')) {
                $table->string('sms_sender_id', 32)->nullable();
            }
            if (! Schema::hasColumn('branches', 'hubdoc_email')) {
                $table->string('hubdoc_email')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('branches')) {
            return;
        }

        $columns = [
            'invoice_legal_name',
            'invoice_abn',
            'invoice_email',
            'invoice_phone',
            'invoice_logo_path',
            'sms_sender_id',
            'hubdoc_email',
        ];

        $existing = array_values(array_filter(
            $columns,
            fn (string $column) => Schema::hasColumn('branches', $column)
        ));

        if ($existing === []) {
            return;
        }

        Schema::table('branches', function (Blueprint $table) use ($existing) {
            $table->dropColumn($existing);
        });
    }
};
