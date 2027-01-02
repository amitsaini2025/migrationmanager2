<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DashboardResponsiveCssTest extends TestCase
{
    #[Test]
    public function dashboard_styles_keep_small_screens_from_overflowing(): void
    {
        $dashboardCss = (string) file_get_contents(public_path('css/dashboard.css'));
        $calendarCss = (string) file_get_contents(public_path('css/dashboard-calendar.css'));
        $myDayCss = (string) file_get_contents(public_path('css/dashboard-my-day.css'));
        $tomSelectCss = (string) file_get_contents(public_path('css/tom-select-layout-compat.css'));
        $dashboardView = (string) file_get_contents(resource_path('views/crm/dashboard-optimized.blade.php'));
        $taskItem = (string) file_get_contents(resource_path('views/components/dashboard/task-item.blade.php'));
        $layout = (string) file_get_contents(resource_path('views/layouts/crm_client_detail_dashboard.blade.php'));

        $this->assertStringContainsString('@media (max-width: 992px)', $dashboardCss);
        $this->assertStringContainsString('body[data-crm-layout="dashboard"] .main-content', $dashboardCss);
        $this->assertStringContainsString('.search-box svg.lucide', $dashboardCss);
        $this->assertStringContainsString('.header-actions .action-btn', $dashboardCss);
        $this->assertStringContainsString('white-space: nowrap', $dashboardCss);

        $this->assertStringContainsString('max-width: min(600px, calc(100vw - 24px))', $dashboardView);
        $this->assertStringContainsString('width: min(600px, calc(100vw - 24px))', $dashboardView);
        $this->assertStringNotContainsString('width: 600px !important', $dashboardView);
        $this->assertMatchesRegularExpression('/\.header-actions\s*\{\s*width:\s*auto;/', $dashboardView);

        $this->assertStringContainsString('@media (max-width: 576px)', $taskItem);
        $this->assertStringContainsString('flex-wrap: wrap', $taskItem);
        $this->assertStringContainsString('white-space: normal', $taskItem);

        $this->assertStringContainsString('.dashboard-calendar-stats', $calendarCss);
        $this->assertStringContainsString('.fc-header-toolbar', $calendarCss);

        $this->assertStringContainsString('.my-day-activity-kpis', $myDayCss);
        $this->assertStringContainsString('grid-template-columns: 1fr;', $myDayCss);

        $this->assertStringContainsString('select.ts-hidden-accessible', $tomSelectCss);
        $this->assertStringContainsString('max-width: 1px !important', $tomSelectCss);

        $this->assertStringContainsString('grid-template-areas:', $layout);
        $this->assertStringContainsString('"left right"', $layout);
        $this->assertStringContainsString('"center center"', $layout);
        $this->assertStringContainsString('overflow-x: auto', $layout);
    }
}
