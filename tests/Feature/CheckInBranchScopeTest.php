<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackStaffCrmActivity;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\CheckinLog;
use App\Models\Staff;
use App\Support\BranchOffice;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CheckInBranchScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            VerifyCsrfToken::class,
            TrackStaffCrmActivity::class,
        ]);

        $this->createSchema();

        Schema::getConnection()->table('branches')->insert([
            ['id' => 6, 'office_name' => 'MELBOURNE'],
            ['id' => 7, 'office_name' => 'ADELAIDE'],
            ['id' => 10, 'office_name' => 'SYDNEY'],
        ]);
    }

    public function test_public_branch_check_in_pages_are_separate(): void
    {
        $this->get('/office-check-in/melbourne')
            ->assertOk()
            ->assertSee('MELBOURNE')
            ->assertSee('office-check-in\/melbourne', false);

        $this->get('/office-check-in/adelaide')
            ->assertOk()
            ->assertSee('ADELAIDE')
            ->assertSee('office-check-in\/adelaide', false);

        $this->get('/office-check-in/sydney')
            ->assertOk()
            ->assertSee('SYDNEY')
            ->assertSee('office-check-in\/sydney', false);
    }

    public function test_legacy_public_check_in_stays_on_melbourne(): void
    {
        $this->get('/office-check-in')
            ->assertOk()
            ->assertSee('MELBOURNE');
    }

    public function test_adelaide_staff_waiting_list_hides_melbourne_visits(): void
    {
        $adelaideStaff = Staff::query()->create([
            'first_name' => 'Adelaide',
            'last_name' => 'Desk',
            'email' => 'adelaide-desk@test.com',
            'password' => Hash::make('password'),
            'role' => 13,
            'status' => 1,
            'office_id' => 7,
        ]);

        CheckinLog::query()->create([
            'visit_purpose' => 'Melbourne visitor',
            'office' => 6,
            'contact_type' => 'Walk-in',
            'status' => 0,
            'date' => now()->toDateString(),
        ]);
        CheckinLog::query()->create([
            'visit_purpose' => 'Adelaide visitor',
            'office' => 7,
            'contact_type' => 'Walk-in',
            'status' => 0,
            'date' => now()->toDateString(),
        ]);

        $this->actingAs($adelaideStaff, 'admin');

        $visible = CheckinLog::query()
            ->where('status', 0)
            ->forOfficeVisitViewer()
            ->pluck('visit_purpose')
            ->all();

        $this->assertSame(['Adelaide visitor'], $visible);
        $this->assertFalse(BranchOffice::viewerCanInspectAllCheckIns($adelaideStaff));
    }

    public function test_adelaide_staff_cannot_complete_a_melbourne_visit(): void
    {
        $adelaideStaff = Staff::query()->create([
            'first_name' => 'Adelaide',
            'last_name' => 'Desk',
            'email' => 'adelaide-complete@test.com',
            'password' => Hash::make('password'),
            'role' => 13,
            'status' => 1,
            'office_id' => 7,
        ]);

        $visit = CheckinLog::query()->create([
            'visit_purpose' => 'Melbourne visitor',
            'office' => 6,
            'contact_type' => 'Walk-in',
            'status' => 2,
            'date' => now()->toDateString(),
            'sesion_start' => now()->format('Y-m-d H:i'),
        ]);

        $this->actingAs($adelaideStaff, 'admin')
            ->post('/complete_session', [
                'id' => $visit->id,
                'attendcountdata' => '00h:04m:00s',
            ])
            ->assertOk();

        $visit->refresh();
        $this->assertSame(2, (int) $visit->status);
    }

    public function test_check_in_slug_maps_to_working_branch(): void
    {
        $this->assertSame(6, BranchOffice::officeIdFromCheckInSlug('melbourne'));
        $this->assertSame(7, BranchOffice::officeIdFromCheckInSlug('adelaide'));
        $this->assertSame(10, BranchOffice::officeIdFromCheckInSlug('sydney'));
        $this->assertNull(BranchOffice::officeIdFromCheckInSlug('india'));
    }

    private function createSchema(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
        });

        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->unsignedInteger('role')->nullable();
            $table->unsignedInteger('status')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->boolean('grant_super_admin_access')->nullable();
            $table->timestamps();
        });

        Schema::create('checkin_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('visit_purpose')->nullable();
            $table->unsignedBigInteger('office')->nullable();
            $table->string('contact_type')->nullable();
            $table->unsignedInteger('status')->nullable();
            $table->date('date')->nullable();
            $table->string('sesion_start')->nullable();
            $table->string('sesion_end')->nullable();
            $table->string('wait_time')->nullable();
            $table->string('attend_time')->nullable();
            $table->unsignedInteger('wait_type')->nullable();
            $table->string('walk_in_phone')->nullable();
            $table->string('walk_in_email')->nullable();
            $table->timestamps();
        });

        Schema::create('checkin_histories', function (Blueprint $table) {
            $table->id();
            $table->string('subject')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('checkin_id')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }
}
