<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EoiDashboardViewTest extends TestCase
{
    #[Test]
    public function dashboard_view_paginates_action_list_and_dates_coming_up(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/crm/eoi-dashboard.blade.php'));

        $this->assertStringContainsString('Action list', $blade);
        $this->assertStringContainsString('Dates coming up', $blade);
        $this->assertStringContainsString('$actions->hasPages()', $blade);
        $this->assertStringContainsString('$dates->hasPages()', $blade);
        $this->assertStringContainsString('$actions->getPageName()', $blade);
        $this->assertStringContainsString('$dates->getPageName()', $blade);
        $this->assertStringContainsString('Files by workflow stage', $blade);
        $this->assertStringContainsString('Workload by person responsible', $blade);
        $this->assertStringContainsString('Person responsible', $blade);
        $this->assertStringContainsString('EOI / ROI Dashboard', $blade);
        $this->assertStringNotContainsString('Officer workload', $blade);
        $this->assertStringContainsString("asset('css/listing-pagination.css')", $blade);
        $this->assertStringContainsString('gsm-pager card-footer', $blade);
        $this->assertStringContainsString('.gsm-pager .pagination li a', $blade);
        $this->assertStringContainsString('.gsm-pager .pagination li.active span', $blade);
    }

    #[Test]
    public function profile_menu_places_eoi_dashboard_below_admin_console(): void
    {
        $header = (string) file_get_contents(base_path('resources/views/Elements/CRM/header_client_detail.blade.php'));
        $adminConsole = strpos($header, '<span>Admin Console</span>');
        $eoiDashboard = strpos($header, '<span>EOI Dashboard</span>');

        $this->assertNotFalse($adminConsole);
        $this->assertNotFalse($eoiDashboard);
        $this->assertTrue($adminConsole < $eoiDashboard);
        $this->assertStringContainsString('in_array(Auth::user()->role, [1, 12])', $header);
        $this->assertStringContainsString('canAccessEoiDashboard()', $header);
    }
}
