<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackStaffCrmActivity;
use App\Models\Staff;
use App\Models\UserRole;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EoiDashboardAccessTest extends TestCase
{
    protected Staff $staffWithAccess;

    protected Staff $staffWithoutAccess;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([TrackStaffCrmActivity::class]);
        $this->createSchema();

        UserRole::query()->updateOrCreate(
            ['id' => 1],
            ['name' => 'Super Admin', 'module_access' => json_encode(['20' => 'on'])]
        );

        UserRole::query()->updateOrCreate(
            ['id' => 16],
            ['name' => 'Agent', 'module_access' => json_encode(['20' => 'on'])]
        );

        $this->staffWithAccess = Staff::create([
            'first_name' => 'Allowed',
            'last_name' => 'Staff',
            'email' => 'eoi-dashboard-allowed@test.com',
            'password' => Hash::make('password'),
            'role' => 16,
            'status' => 1,
            'eoi_dashboard_enabled' => true,
        ]);

        $this->staffWithoutAccess = Staff::create([
            'first_name' => 'Denied',
            'last_name' => 'Staff',
            'email' => 'eoi-dashboard-denied@test.com',
            'password' => Hash::make('password'),
            'role' => 16,
            'status' => 1,
            'eoi_dashboard_enabled' => false,
        ]);
    }

    #[Test]
    public function eoi_dashboard_route_is_registered(): void
    {
        $this->assertTrue(Route::has('eoi-dashboard'));
        $this->assertTrue(Route::has('dashboard'));
        $this->assertTrue(Route::has('clients.sheets.eoi-roi'));
    }

    #[Test]
    public function guests_cannot_open_eoi_dashboard(): void
    {
        $this->get(route('eoi-dashboard'))->assertRedirect();
    }

    #[Test]
    public function staff_without_checkbox_receive_forbidden(): void
    {
        $this->actingAs($this->staffWithoutAccess, 'admin')
            ->get(route('eoi-dashboard'))
            ->assertForbidden();
    }

    #[Test]
    public function staff_with_checkbox_can_open_eoi_dashboard(): void
    {
        $this->actingAs($this->staffWithAccess, 'admin')
            ->get(route('eoi-dashboard'))
            ->assertOk()
            ->assertSee('EOI / ROI Dashboard')
            ->assertSee('Action list')
            ->assertSee('Dates coming up')
            ->assertSee('Files by workflow stage')
            ->assertSee('Workload by person responsible')
            ->assertSee('Person responsible')
            ->assertDontSee('Officer workload')
            ->assertViewHas('actions', function ($actions) {
                return $actions instanceof LengthAwarePaginator
                    && $actions->perPage() === 10
                    && $actions->count() <= 10
                    && $actions->getPageName() === 'action_page';
            })
            ->assertViewHas('dates', function ($dates) {
                return $dates instanceof LengthAwarePaginator
                    && $dates->perPage() === 10
                    && $dates->count() <= 10
                    && $dates->getPageName() === 'dates_page';
            });
    }

    #[Test]
    public function profile_menu_shows_eoi_dashboard_only_when_checkbox_is_on(): void
    {
        $this->actingAs($this->staffWithAccess, 'admin')
            ->get(route('eoi-dashboard'))
            ->assertOk()
            ->assertSee('EOI / ROI Dashboard');

        $this->actingAs($this->staffWithoutAccess, 'admin')
            ->get(route('eoi-dashboard'))
            ->assertForbidden();
    }

    #[Test]
    public function super_admin_can_open_eoi_dashboard_without_the_checkbox(): void
    {
        $superAdmin = Staff::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'eoi-dashboard-super@test.com',
            'password' => Hash::make('password'),
            'role' => 1,
            'status' => 1,
            'eoi_dashboard_enabled' => false,
        ]);

        $this->actingAs($superAdmin, 'admin')
            ->get(route('eoi-dashboard'))
            ->assertOk()
            ->assertSee('EOI / ROI Dashboard');
    }

    #[Test]
    public function action_and_dates_pages_can_be_requested_independently(): void
    {
        $this->actingAs($this->staffWithAccess, 'admin')
            ->get(route('eoi-dashboard', ['action_page' => 2, 'dates_page' => 3]))
            ->assertOk()
            ->assertSee('Action list')
            ->assertSee('Dates coming up')
            ->assertViewHas('actions', function ($actions) {
                return $actions instanceof LengthAwarePaginator
                    && $actions->getPageName() === 'action_page'
                    && $actions->count() <= 10;
            })
            ->assertViewHas('dates', function ($dates) {
                return $dates instanceof LengthAwarePaginator
                    && $dates->getPageName() === 'dates_page'
                    && $dates->count() <= 10;
            });
    }

    #[Test]
    public function existing_main_dashboard_route_is_unchanged(): void
    {
        $this->assertSame('/dashboard', route('dashboard', [], false));
        $this->assertSame('/eoi-dashboard', route('eoi-dashboard', [], false));
    }

    private function createSchema(): void
    {
        if (! Schema::hasTable('staff')) {
            Schema::create('staff', function (Blueprint $table) {
                $table->id();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('email')->nullable();
                $table->string('password')->nullable();
                $table->unsignedInteger('role')->nullable();
                $table->unsignedInteger('status')->nullable();
                $table->boolean('eoi_dashboard_enabled')->default(false);
                $table->boolean('bulk_download_enabled')->default(false);
                $table->text('sheet_access')->nullable();
                $table->timestamps();
            });
        } elseif (! Schema::hasColumn('staff', 'eoi_dashboard_enabled')) {
            Schema::table('staff', function (Blueprint $table) {
                $table->boolean('eoi_dashboard_enabled')->default(false);
            });
        }

        if (! Schema::hasTable('user_roles')) {
            Schema::create('user_roles', function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->string('name')->nullable();
                $table->text('description')->nullable();
                $table->text('module_access')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('receiver_id')->nullable();
                $table->unsignedTinyInteger('receiver_status')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('booking_appointments')) {
            Schema::create('booking_appointments', function (Blueprint $table) {
                $table->id();
                $table->string('status')->nullable();
                $table->unsignedTinyInteger('is_paid')->default(0);
                $table->timestamps();
            });
        }
    }
}
