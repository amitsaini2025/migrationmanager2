<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\ClientMatter;
use App\Models\Staff;
use App\Support\BranchOffice;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LeadBranchOfficeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();

        DB::table('branches')->insert([
            ['id' => 6, 'office_name' => 'MELBOURNE'],
            ['id' => 7, 'office_name' => 'ADELAIDE'],
            ['id' => 8, 'office_name' => 'INDIA'],
            ['id' => 9, 'office_name' => 'REMOTE'],
        ]);
    }

    #[Test]
    public function new_lead_defaults_to_the_staff_branch(): void
    {
        $staff = new Staff;
        $staff->office_id = 7;

        $this->assertSame(7, BranchOffice::defaultOfficeIdForStaff($staff));
    }

    #[Test]
    public function india_or_remote_staff_default_new_leads_to_melbourne(): void
    {
        $staff = new Staff;
        $staff->office_id = 8;

        $this->assertSame(6, BranchOffice::defaultOfficeIdForStaff($staff));
        $this->assertEqualsCanonicalizing([6, 7], BranchOffice::workingOfficeIds());
    }

    #[Test]
    public function conversion_uses_the_office_chosen_on_the_form(): void
    {
        DB::table('admins')->insert([
            'id' => 1,
            'type' => 'client',
            'office_id' => 6,
        ]);

        $record = Admin::query()->find(1);
        $staff = new Staff;
        $staff->office_id = 6;

        $this->assertSame(7, BranchOffice::officeIdForConvertedLeadMatter($record, 7, $staff));
    }

    #[Test]
    public function conversion_falls_back_to_the_lead_branch_when_the_form_office_is_empty(): void
    {
        DB::table('admins')->insert([
            'id' => 3,
            'type' => 'client',
            'office_id' => 7,
        ]);

        $record = Admin::query()->find(3);
        $staff = new Staff;
        $staff->office_id = 6;

        $this->assertSame(7, BranchOffice::officeIdForConvertedLeadMatter($record, null, $staff));
    }

    #[Test]
    public function later_matters_keep_the_form_or_staff_branch(): void
    {
        DB::table('admins')->insert([
            'id' => 2,
            'type' => 'client',
            'office_id' => 7,
        ]);
        DB::table('client_matters')->insert([
            'id' => 1,
            'client_id' => 2,
            'office_id' => 7,
        ]);

        $record = Admin::query()->find(2);
        $staff = new Staff;
        $staff->office_id = 6;

        $this->assertSame(6, BranchOffice::officeIdForConvertedLeadMatter($record, 6, $staff));
        $this->assertSame(1, ClientMatter::query()->where('client_id', 2)->count());
    }

    private function createSchema(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
        });
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->unsignedInteger('office_id')->nullable();
        });
        Schema::create('client_matters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedInteger('office_id')->nullable();
        });
        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('office_id')->nullable();
        });
    }
}
