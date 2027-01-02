<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackStaffCrmActivity;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BranchSetupPromptTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            VerifyCsrfToken::class,
            TrackStaffCrmActivity::class,
        ]);

        $this->createSchema();

        DB::table('branches')->insert([
            'id' => 10,
            'office_name' => 'SYDNEY',
            'principal_staff_id' => null,
        ]);
    }

    #[Test]
    public function sydney_mara_is_redirected_from_dashboard_to_branch_setup(): void
    {
        $staff = $this->makeStaff(1, 1);

        $this->actingAs($staff, 'admin')
            ->get('/dashboard')
            ->assertRedirect(route('branch-setup.show'));
    }

    #[Test]
    public function sydney_mara_can_open_the_setup_page(): void
    {
        $staff = $this->makeStaff(1, 1);

        $this->actingAs($staff, 'admin')
            ->get(route('branch-setup.show'))
            ->assertOk()
            ->assertSee('Complete SYDNEY setup')
            ->assertSee('Principal MARA agent');
    }

    #[Test]
    public function sydney_mara_can_save_missing_setup_and_continue(): void
    {
        $staff = $this->makeStaff(1, 1);

        $this->actingAs($staff, 'admin')
            ->post(route('branch-setup.update'), [
                'principal_staff_id' => 1,
                'address' => '1 George Street',
                'city' => 'Sydney',
                'state' => 'NSW',
                'phone' => '0290000000',
                'invoice_legal_name' => 'Sydney Legal Pty Ltd',
                'invoice_abn' => '12345678901',
                'invoice_email' => 'accounts.sydney@example.test',
                'invoice_phone' => '0290000000',
                'sms_sender_id' => 'SYDNEYCRM',
                'hubdoc_email' => 'hubdoc.sydney@example.test',
                'mailbox_email' => 'sydney@example.test',
                'mailbox_display_name' => 'Sydney',
                'team_name' => 'Sydney Team',
                'consultant_name' => 'Sydney Consultant',
                'consultant_email' => 'consultant.sydney@example.test',
            ])
            ->assertRedirect(route('dashboard'));

        $this->actingAs($staff->fresh(), 'admin')
            ->get('/dashboard')
            ->assertRedirect();
        $this->assertNotEquals(
            route('branch-setup.show'),
            $this->actingAs($staff->fresh(), 'admin')->get('/dashboard')->headers->get('Location')
        );
    }

    #[Test]
    public function non_mara_staff_can_open_dashboard_without_setup_prompt(): void
    {
        $staff = $this->makeStaff(0, 1);

        $response = $this->actingAs($staff, 'admin')->get('/dashboard');

        $this->assertNotEquals(route('branch-setup.show'), $response->headers->get('Location'));
    }

    private function makeStaff(int $isMigrationAgent, int $id): Staff
    {
        DB::table('staff')->insert([
            'id' => $id,
            'first_name' => 'Staff',
            'last_name' => (string) $id,
            'email' => 'staff'.$id.'-'.$isMigrationAgent.'@example.test',
            'password' => Hash::make('password'),
            'status' => 1,
            'role' => 16,
            'office_id' => 10,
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
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('zip')->nullable();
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
            $table->unsignedInteger('role')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->unsignedInteger('is_migration_agent')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('emails', function (Blueprint $table) {
            $table->id();
            $table->string('email')->nullable();
            $table->string('display_name')->nullable();
            $table->boolean('status')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->timestamps();
        });
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->timestamps();
        });
        Schema::create('appointment_consultants', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('calendar_type')->nullable();
            $table->string('location')->nullable();
            $table->boolean('is_active')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->timestamps();
        });
        Schema::create('booking_appointments', function (Blueprint $table) {
            $table->id();
            $table->string('status')->nullable();
            $table->boolean('is_paid')->nullable();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('receiver_id')->nullable();
            $table->unsignedInteger('receiver_status')->nullable();
        });
        Schema::create('user_roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->text('module_access')->nullable();
        });
    }
}
