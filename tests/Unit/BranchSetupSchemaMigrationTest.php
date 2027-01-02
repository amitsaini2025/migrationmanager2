<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BranchSetupSchemaMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
    }

    #[Test]
    public function setup_migrations_add_branch_owned_columns(): void
    {
        $this->runSetupMigrations();

        $this->assertTrue(Schema::hasColumn('branches', 'invoice_legal_name'));
        $this->assertTrue(Schema::hasColumn('branches', 'invoice_abn'));
        $this->assertTrue(Schema::hasColumn('branches', 'sms_sender_id'));
        $this->assertTrue(Schema::hasColumn('branches', 'hubdoc_email'));
        $this->assertTrue(Schema::hasTable('teams'));
        $this->assertTrue(Schema::hasColumn('teams', 'office_id'));
        $this->assertTrue(Schema::hasColumn('emails', 'office_id'));
        $this->assertTrue(Schema::hasColumn('sms_templates', 'office_id'));
        $this->assertTrue(Schema::hasColumn('email_templates', 'office_id'));
        $this->assertTrue(Schema::hasColumn('email_labels', 'office_id'));
        $this->assertTrue(Schema::hasColumn('sms_logs', 'office_id'));
        $this->assertTrue(Schema::hasColumn('booking_appointments', 'office_id'));
        $this->assertTrue(Schema::hasColumn('appointment_consultants', 'office_id'));
    }

    #[Test]
    public function backfill_keeps_current_setup_with_melbourne_and_adelaide_booking(): void
    {
        DB::table('branches')->insert([
            ['id' => 6, 'office_name' => 'MELBOURNE'],
            ['id' => 7, 'office_name' => 'ADELAIDE'],
        ]);
        DB::table('emails')->insert(['id' => 1, 'email' => 'melbourne@example.test']);
        DB::table('booking_appointments')->insert([
            ['id' => 1, 'location' => 'melbourne'],
            ['id' => 2, 'location' => 'adelaide'],
        ]);
        DB::table('appointment_consultants')->insert([
            ['id' => 1, 'name' => 'Melbourne Consultant', 'location' => 'melbourne'],
            ['id' => 2, 'name' => 'Adelaide Consultant', 'location' => 'adelaide'],
        ]);
        DB::table('sms_templates')->insert([
            'id' => 1,
            'title' => 'Shared reminder',
            'message' => 'Hello',
        ]);

        $this->runSetupMigrations();

        $this->assertSame(6, (int) DB::table('emails')->where('id', 1)->value('office_id'));
        $this->assertSame(6, (int) DB::table('booking_appointments')->where('id', 1)->value('office_id'));
        $this->assertSame(7, (int) DB::table('booking_appointments')->where('id', 2)->value('office_id'));
        $this->assertSame(6, (int) DB::table('appointment_consultants')->where('id', 1)->value('office_id'));
        $this->assertSame(7, (int) DB::table('appointment_consultants')->where('id', 2)->value('office_id'));
        $this->assertNull(DB::table('sms_templates')->where('id', 1)->value('office_id'));
    }

    private function runSetupMigrations(): void
    {
        foreach ([
            '2027_01_02_191914_add_branch_setup_fields_to_branches_table.php',
            '2027_01_02_191915_add_office_id_to_teams_table.php',
            '2027_01_02_191916_add_office_id_to_emails_table.php',
            '2027_01_02_191917_add_office_id_to_sms_templates_table.php',
            '2027_01_02_191918_add_office_id_to_email_templates_table.php',
            '2027_01_02_191920_add_office_id_to_email_labels_table.php',
            '2027_01_02_191921_add_office_id_to_sms_logs_table.php',
            '2027_01_02_191922_add_office_id_to_booking_appointments_table.php',
            '2027_01_02_191923_add_office_id_to_appointment_consultants_table.php',
            '2027_01_02_191924_allow_sydney_on_appointment_location_checks.php',
            '2027_01_02_191926_backfill_branch_setup_offices_to_melbourne.php',
        ] as $file) {
            $migration = require database_path('migrations/'.$file);
            $migration->up();
        }
    }

    private function createSchema(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
        });
        Schema::create('emails', function (Blueprint $table) {
            $table->id();
            $table->string('email')->nullable();
        });
        Schema::create('sms_templates', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->text('message')->nullable();
        });
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
        });
        Schema::create('email_labels', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
        });
        Schema::create('sms_logs', function (Blueprint $table) {
            $table->id();
            $table->string('recipient_phone')->nullable();
        });
        Schema::create('booking_appointments', function (Blueprint $table) {
            $table->id();
            $table->string('location')->nullable();
        });
        Schema::create('appointment_consultants', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('location')->nullable();
        });
    }
}
