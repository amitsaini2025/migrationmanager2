<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $columns = ['roi_required', 'roi_submitted_date', 'invitation_type', 'response_deadline'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('client_eoi_references')) {
            return;
        }

        $missing = array_filter($this->columns, fn (string $column) => ! Schema::hasColumn('client_eoi_references', $column));
        if ($missing === []) {
            return;
        }

        Schema::table('client_eoi_references', function (Blueprint $table) use ($missing) {
            foreach ($missing as $column) {
                if (in_array($column, ['roi_submitted_date', 'response_deadline'], true)) {
                    $table->date($column)->nullable();
                } else {
                    $table->string($column, 30)->nullable();
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('client_eoi_references')) {
            return;
        }

        $existing = array_values(array_filter($this->columns, fn (string $column) => Schema::hasColumn('client_eoi_references', $column)));
        if ($existing === []) {
            return;
        }

        Schema::table('client_eoi_references', function (Blueprint $table) use ($existing) {
            $table->dropColumn($existing);
        });
    }
};
