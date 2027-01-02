<?php

namespace Tests\Unit;

use App\Models\Staff;
use App\Support\BranchSetupChecklist;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BranchSetupChecklistTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();

        DB::table('branches')->insert([
            'id' => 6,
            'office_name' => 'MELBOURNE',
            'principal_staff_id' => 1,
            'invoice_legal_name' => null,
            'sms_sender_id' => null,
            'hubdoc_email' => null,
        ]);
        DB::table('branches')->insert([
            'id' => 10,
            'office_name' => 'SYDNEY',
            'principal_staff_id' => null,
            'address' => null,
            'phone' => null,
            'invoice_legal_name' => null,
            'invoice_abn' => null,
            'invoice_email' => null,
            'invoice_phone' => null,
            'sms_sender_id' => null,
            'hubdoc_email' => null,
        ]);
    }

    #[Test]
    public function melbourne_mara_is_complete_when_principal_and_legacy_setup_exist(): void
    {
        config(['services.cellcast.sender_id' => 'BANSALIMMI']);

        $staff = $this->makeStaff(1, 6, 1);
        DB::table('emails')->insert(['email' => 'melbourne@example.test', 'status' => 1, 'office_id' => 6]);
        DB::table('appointment_consultants')->insert(['name' => 'Melbourne Consultant', 'location' => 'melbourne', 'office_id' => 6]);

        $this->assertSame([], (new BranchSetupChecklist)->missingItems($staff));
    }

    #[Test]
    public function melbourne_mara_is_asked_when_principal_is_missing(): void
    {
        config(['services.cellcast.sender_id' => 'BANSALIMMI']);
        DB::table('branches')->where('id', 6)->update(['principal_staff_id' => null]);

        $staff = $this->makeStaff(1, 6, 1);
        DB::table('emails')->insert(['email' => 'melbourne@example.test', 'status' => 1, 'office_id' => 6]);
        DB::table('appointment_consultants')->insert(['name' => 'Melbourne Consultant', 'location' => 'melbourne', 'office_id' => 6]);

        $missing = collect((new BranchSetupChecklist)->missingItems($staff))->pluck('key')->all();

        $this->assertSame(['principal'], $missing);
    }

    #[Test]
    public function sydney_mara_is_asked_for_missing_setup(): void
    {
        $staff = $this->makeStaff(2, 10, 1);
        $missing = collect((new BranchSetupChecklist)->missingItems($staff))->pluck('key')->all();

        $this->assertContains('principal', $missing);
        $this->assertContains('invoice', $missing);
        $this->assertContains('mailbox', $missing);
        $this->assertContains('sms', $missing);
        $this->assertContains('team', $missing);
    }

    #[Test]
    public function non_mara_staff_are_not_prompted(): void
    {
        $staff = $this->makeStaff(3, 10, 0);

        $this->assertFalse((new BranchSetupChecklist)->shouldPrompt($staff));
        $this->assertSame([], (new BranchSetupChecklist)->missingItems($staff));
    }

    private function makeStaff(int $id, int $officeId, int $isMigrationAgent): Staff
    {
        DB::table('staff')->insert([
            'id' => $id,
            'first_name' => 'Agent',
            'last_name' => (string) $id,
            'email' => 'agent'.$id.'@example.test',
            'password' => Hash::make('password'),
            'status' => 1,
            'office_id' => $officeId,
            'is_migration_agent' => $isMigrationAgent,
        ]);

        return Staff::query()->findOrFail($id);
    }

    private function createSchema(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('mobile')->nullable();
            $table->unsignedBigInteger('principal_staff_id')->nullable();
            $table->string('invoice_legal_name')->nullable();
            $table->string('invoice_abn')->nullable();
            $table->string('invoice_email')->nullable();
            $table->string('invoice_phone')->nullable();
            $table->string('sms_sender_id')->nullable();
            $table->string('hubdoc_email')->nullable();
        });
        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->unsignedInteger('status')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->unsignedInteger('is_migration_agent')->nullable();
            $table->timestamps();
        });
        Schema::create('emails', function (Blueprint $table) {
            $table->id();
            $table->string('email')->nullable();
            $table->boolean('status')->nullable();
            $table->unsignedInteger('office_id')->nullable();
        });
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->unsignedInteger('office_id')->nullable();
        });
        Schema::create('appointment_consultants', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('location')->nullable();
            $table->unsignedInteger('office_id')->nullable();
        });
    }
}
