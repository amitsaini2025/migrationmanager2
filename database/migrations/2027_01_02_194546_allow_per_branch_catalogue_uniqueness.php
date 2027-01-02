<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Copied templates need uniqueness per branch, not across the whole CRM.
     */
    public function up(): void
    {
        if (Schema::hasTable('sms_templates') && Schema::hasColumn('sms_templates', 'office_id')) {
            $this->dropIndexIfExists('sms_templates', 'sms_templates_alias_unique');

            Schema::table('sms_templates', function (Blueprint $table) {
                $table->unique(['alias', 'office_id'], 'sms_templates_alias_office_unique');
            });
        }

        if (Schema::hasTable('email_templates') && Schema::hasColumn('email_templates', 'office_id')) {
            $this->dropIndexIfExists('email_templates', 'email_templates_matter_first_unique');

            $driver = Schema::getConnection()->getDriverName();
            if (in_array($driver, ['pgsql', 'sqlite'], true)) {
                DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS email_templates_matter_first_office_unique ON email_templates (matter_id, office_id) WHERE type = \'matter_first\'');
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sms_templates')) {
            $this->dropIndexIfExists('sms_templates', 'sms_templates_alias_office_unique');

            Schema::table('sms_templates', function (Blueprint $table) {
                $table->unique('alias', 'sms_templates_alias_unique');
            });
        }

        if (Schema::hasTable('email_templates')) {
            $this->dropIndexIfExists('email_templates', 'email_templates_matter_first_office_unique');

            $driver = Schema::getConnection()->getDriverName();
            if (in_array($driver, ['pgsql', 'sqlite'], true)) {
                DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS email_templates_matter_first_unique ON email_templates (matter_id) WHERE type = \'matter_first\'');
            }
        }
    }

    private function dropIndexIfExists(string $table, string $index): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE '.$table.' DROP CONSTRAINT IF EXISTS '.$index);
            DB::statement('DROP INDEX IF EXISTS '.$index);

            return;
        }

        if ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS '.$index);

            return;
        }

        try {
            Schema::table($table, function (Blueprint $blueprint) use ($index) {
                $blueprint->dropUnique($index);
            });
        } catch (Throwable) {
            // Index may already be absent on this copy of the database.
        }
    }
};
