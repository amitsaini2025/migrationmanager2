<?php

namespace Tests\Unit;

use App\Http\Controllers\CRM\EoiRoiSheetController;
use App\Support\EoiRoiSheetPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EoiRoiSheetViewTest extends TestCase
{
    #[Test]
    public function sheet_view_uses_new_design_and_keeps_existing_features(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/crm/clients/sheets/eoi-roi.blade.php'));

        $this->assertStringContainsString('class="gsm"', $blade);
        $this->assertStringContainsString('EOI/ROI Sheet', $blade);
        $this->assertStringContainsString('gsm-sheet', $blade);
        $this->assertStringContainsString('occ-cell', $blade);
        $this->assertStringContainsString('workflow-cell', $blade);
        $this->assertStringContainsString('roi-cell', $blade);
        $this->assertStringContainsString('max-width:148px', $blade);
        $this->assertStringContainsString('max-width:118px', $blade);
        $this->assertStringContainsString('max-width:128px', $blade);
        $this->assertStringContainsString('max-width:84px', $blade);
        $this->assertStringNotContainsString('frozen-col', $blade);
        $this->assertStringNotContainsString('class="table table-hover eoi-roi-table"', $blade);

        foreach ([
            'Client',
            'Alert',
            'EOI ref',
            'Subclass(es)',
            'State(s)',
            'Occupation',
            'Points',
            'Submission',
            'ROI',
            'Status',
            'Workflow stage',
            'Handling office',
            'Migration agent',
            'Person assisting',
            'Follow-up',
            'Next action',
        ] as $column) {
            $this->assertStringContainsString('>'.$column.'</th>', $blade);
        }

        $this->assertStringContainsString('>#</th>', $blade);
        $this->assertStringNotContainsString('>Officer</th>', $blade);

        foreach ([
            'Current Job',
            'Marital Status',
            'Partner Points',
            'Deadline',
            'Comments',
            'Last EOI/ROI Sent',
            'Verification Date',
            'Verified By',
        ] as $removedColumn) {
            $this->assertStringNotContainsString('>'.$removedColumn.'</th>', $blade);
        }

        $this->assertStringNotContainsString('class="pin-cell"', $blade);

        $this->assertStringContainsString('pin-star', $blade);
        $this->assertStringContainsString('comment-cell-editable', $blade);
        $this->assertStringNotContainsString('>Insights</a>', $blade);
        $this->assertStringContainsString('id="resetFilters"', $blade);
        $this->assertStringContainsString('class="gsm-ga"', $blade);
        $this->assertStringContainsString('class="gsm-chips-row"', $blade);
        $this->assertStringContainsString('id="resetFilters">Clear filters</a>', $blade);
        $this->assertStringContainsString('>Clear filters</a>', $blade);
        $this->assertTrue(strpos($blade, 'id="chips"') < strpos($blade, 'id="resetFilters"'));
        $this->assertStringContainsString('id="per_page"', $blade);
        $this->assertStringContainsString('per-page-control', $blade);
        $this->assertStringContainsString('[10, 20, 25, 50, 100, 200]', $blade);
        $this->assertStringNotContainsString('Show more', $blade);
        $this->assertStringContainsString('class="eoi-alert-more"', $blade);
        $this->assertStringContainsString('class="eoi-alert-extra"', $blade);
        $this->assertStringContainsString('.eoi-alert-more', $blade);
        $this->assertStringContainsString('aria-expanded', $blade);
        $this->assertStringContainsString("'less'", $blade);
        $this->assertStringContainsString('id="filterForm"', $blade);
        $this->assertStringContainsString('name="search"', $blade);
        $this->assertStringContainsString('name="stage"', $blade);
        $this->assertStringContainsString('name="handling_office"', $blade);
        $this->assertStringContainsString('name="migration_agent"', $blade);
        $this->assertStringContainsString('name="person_responsible"', $blade);
        $this->assertStringContainsString('name="person_assisting"', $blade);
        $this->assertStringContainsString('>Handling office', $blade);
        $this->assertStringContainsString('>Migration agent', $blade);
        $this->assertStringContainsString('>Person responsible', $blade);
        $this->assertStringContainsString('>Person assisting', $blade);
        $this->assertStringNotContainsString('name="officer"', $blade);
        $this->assertStringContainsString('name="state"', $blade);
        $this->assertStringContainsString('name="sort_by"', $blade);
        $this->assertStringNotContainsString('>Submission date</option>', $blade);
        $this->assertStringContainsString('value="urgent"', $blade);
        $this->assertStringContainsString('>Most urgent</option>', $blade);
        $this->assertStringContainsString("'FED' => 'Federal'", $blade);
        $this->assertStringContainsString('No files match these filters.', $blade);
        $this->assertStringContainsString("'tab' => 'workflow'", $blade);
        $this->assertStringContainsString('id="chips"', $blade);
        $this->assertStringNotContainsString('name="office[]"', $blade);
        $this->assertStringNotContainsString('name="eoi_status"', $blade);
        $this->assertStringNotContainsString('name="subclass[]"', $blade);
        $this->assertStringNotContainsString('name="from_date"', $blade);
        $this->assertStringNotContainsString('name="occupation"', $blade);
        $this->assertStringNotContainsString('Apply Filters', $blade);
        $this->assertStringNotContainsString('data-chip="all"', $blade);
        $this->assertStringContainsString('toggle-pin', $blade);
        $this->assertStringContainsString('/comment', $blade);
        $this->assertStringContainsString('$rows->hasPages()', $blade);
        $controller = (string) file_get_contents(base_path('app/Http/Controllers/CRM/EoiRoiSheetController.php'));
        $this->assertStringContainsString('EoiRoiWorkflowStages::sheetFilterStages()', $controller);
        $this->assertStringContainsString("\$request->get('per_page', 10)", $controller);
        $this->assertStringContainsString('[10, 20, 25, 50, 100, 200]', $controller);
        $this->assertStringContainsString("\$request->input('sort_by', 'urgent')", $controller);
        $this->assertStringContainsString("'urgent' => \$query->orderByRaw(\$followUpSql.' ASC NULLS LAST')", $controller);
        $this->assertStringContainsString('EOI_submission_date{$eoiQuote} DESC', $controller);
        $this->assertStringNotContainsString('id="csv"', $blade);
        $this->assertStringNotContainsString('Export CSV', $blade);
        $this->assertStringContainsString('listingCount', $blade);
        $this->assertStringContainsString('Follow-up and next action can be edited in the sheet.', $blade);
        $this->assertStringContainsString('sheet-field', $blade);
        $this->assertStringNotContainsString('data-field="officer"', $blade);
        $this->assertStringContainsString('data-field="follow_up"', $blade);
        $this->assertStringContainsString('data-field="next_action"', $blade);
        $this->assertStringContainsString('/sheet-field', $blade);
        $this->assertStringNotContainsString('Back to Clients', $blade);
        $this->assertStringNotContainsString('sheet-tabs', $blade);
    }

    #[Test]
    public function sheet_view_offers_column_display_for_every_column(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/crm/clients/sheets/eoi-roi.blade.php'));

        $this->assertStringContainsString('id="sheetColumnToggleBtn"', $blade);
        $this->assertStringContainsString('Display All', $blade);
        $this->assertStringContainsString('name="sheet_column"', $blade);
        $this->assertStringContainsString("route('clients.sheets.eoi-roi.columns')", $blade);
        $this->assertTrue(Route::has('clients.sheets.eoi-roi.columns'));
        $this->assertTrue(strpos($blade, '</form>') < strpos($blade, 'id="sheetColumnToggleBtn"'));
        $this->assertTrue(strpos($blade, 'id="sheetColumnToggleBtn"') < strpos($blade, 'id="per_page"'));

        $toggleable = EoiRoiSheetPresenter::toggleableTableColumns();
        $expected = array_merge(EoiRoiSheetPresenter::lockedTableColumns(), array_keys($toggleable));

        preg_match_all('/<th data-sheet-col="([a-z_]+)"/', $blade, $headers);
        preg_match_all('/<td data-sheet-col="([a-z_]+)"/', $blade, $cells);
        $this->assertSame($expected, $headers[1]);
        $this->assertSame($expected, $cells[1]);

        foreach ($toggleable as $key => $label) {
            $this->assertMatchesRegularExpression('/<th data-sheet-col="'.$key.'"[^>]*>'.preg_quote($label, '/').'<\/th>/', $blade);
            $this->assertSame(2, substr_count($blade, "\$sheetColClass('".$key."')"));
        }

        foreach (['client_name', 'eoi_number', 'occupation', 'individual_points', 'submission_date', 'eoi_status'] as $sort) {
            $this->assertStringContainsString('data-sort="'.$sort.'"', $blade);
        }
    }

    #[Test]
    public function column_preferences_are_saved_separately_from_the_pr_sheet(): void
    {
        session(['visa_application_sheet_column_preferences' => ['visa']]);
        $controller = $this->columnController(true);

        $response = $controller->saveSheetColumns($this->columnRequest(['visible_columns' => ['alert', 'roi', 'alert']]));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['success' => true, 'visible_columns' => ['alert', 'roi']], $response->getData(true));
        $this->assertSame(['alert', 'roi'], session('eoi_roi_sheet_column_preferences'));
        $this->assertSame(['visa'], session('visa_application_sheet_column_preferences'));

        $controller->saveSheetColumns($this->columnRequest([]));
        $this->assertTrue(session()->has('eoi_roi_sheet_column_preferences'));
        $this->assertSame([], session('eoi_roi_sheet_column_preferences'));
    }

    #[Test]
    public function column_preferences_reject_unknown_columns(): void
    {
        $this->expectException(ValidationException::class);

        $this->columnController(true)->saveSheetColumns($this->columnRequest(['visible_columns' => ['client']]));
    }

    #[Test]
    public function column_preferences_require_sheet_access(): void
    {
        $response = $this->columnController(false)->saveSheetColumns($this->columnRequest(['visible_columns' => ['alert']]));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertFalse(session()->has('eoi_roi_sheet_column_preferences'));
    }

    #[Test]
    public function insights_view_still_links_back_to_the_list_sheet(): void
    {
        $insights = (string) file_get_contents(base_path('resources/views/crm/clients/sheets/eoi-roi-insights.blade.php'));

        $this->assertStringContainsString("route('clients.sheets.eoi-roi'", $insights);
        $this->assertStringContainsString("route('clients.sheets.eoi-roi.insights'", $insights);
        $this->assertTrue(Route::has('clients.sheets.eoi-roi.insights'));
    }

    private function columnController(bool $allowed): EoiRoiSheetController
    {
        $controller = Mockery::mock(EoiRoiSheetController::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $controller->shouldReceive('hasModuleAccess')->andReturn(true);
        $controller->shouldReceive('canAccessCrmSheet')->with('eoi-roi')->andReturn($allowed);

        return $controller;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function columnRequest(array $input): Request
    {
        return Request::create('/clients/sheets/eoi-roi/columns', 'POST', $input);
    }
}
