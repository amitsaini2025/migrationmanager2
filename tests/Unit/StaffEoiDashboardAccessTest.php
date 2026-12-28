<?php

namespace Tests\Unit;

use App\Models\Staff;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StaffEoiDashboardAccessTest extends TestCase
{
    #[Test]
    public function dashboard_access_is_off_by_default(): void
    {
        $staff = new Staff;

        $this->assertFalse($staff->canAccessEoiDashboard());
    }

    #[Test]
    public function dashboard_access_follows_the_staff_flag(): void
    {
        $staff = new Staff;
        $staff->role = 16;
        $staff->eoi_dashboard_enabled = true;

        $this->assertTrue($staff->canAccessEoiDashboard());

        $staff->eoi_dashboard_enabled = false;

        $this->assertFalse($staff->canAccessEoiDashboard());
    }

    #[Test]
    public function super_admin_always_has_dashboard_access(): void
    {
        $staff = new Staff;
        $staff->role = 1;
        $staff->eoi_dashboard_enabled = false;

        $this->assertTrue($staff->canAccessEoiDashboard());
    }

    #[Test]
    public function admin_role_still_needs_the_checkbox(): void
    {
        $staff = new Staff;
        $staff->role = 12;
        $staff->eoi_dashboard_enabled = false;

        $this->assertFalse($staff->canAccessEoiDashboard());
    }
}
