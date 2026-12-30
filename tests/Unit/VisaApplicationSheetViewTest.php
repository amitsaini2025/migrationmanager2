<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VisaApplicationSheetViewTest extends TestCase
{
    #[Test]
    public function visa_application_sheet_uses_html_design_and_html_table_columns(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/crm/clients/sheets/visa-application-sheet.blade.php'));
        $legacySheet = (string) file_get_contents(base_path('resources/views/crm/clients/sheets/visa-type-sheet.blade.php'));
        $controller = (string) file_get_contents(base_path('app/Http/Controllers/CRM/VisaTypeSheetController.php'));

        $this->assertStringContainsString('class="gsm"', $blade);
        $this->assertStringContainsString('gsm-sheet', $blade);
        $this->assertStringContainsString('Visa Application Sheet', $blade);
        $this->assertStringContainsString('Ongoing', $blade);
        $this->assertStringContainsString('Lodged', $blade);
        $this->assertStringContainsString('Checklist', $blade);
        $this->assertStringContainsString('Discontinue', $blade);

        foreach ([
            'Client',
            'Alert',
            'Visa',
            'Nomination',
            'Lodge by',
            'Visa lodged',
            'Information request',
            'Decision',
            'Workflow stage',
            'Handling office',
            'Migration agent',
            'Person responsible',
            'Person assisting',
            'Follow-up',
            'Next action',
        ] as $column) {
            $this->assertStringContainsString('>'.$column.'</th>', $blade);
        }

        $this->assertStringContainsString('>#</th>', $blade);
        $this->assertStringContainsString('id="sheetColumnToggleBtn"', $blade);
        $this->assertStringContainsString('Display All', $blade);
        $this->assertStringContainsString('name="sheet_column"', $blade);
        $this->assertStringContainsString('data-sheet-col="client"', $blade);
        $this->assertStringContainsString('clients.sheets.visa-application.columns', $blade);
        $this->assertStringContainsString('saveVisaApplicationSheetColumns', $controller);
        $this->assertStringNotContainsString('sheetColumnToggleBtn', $legacySheet);
        foreach ([
            '>Verified</th>',
            '>Matter / Course</th>',
            '>Payment Received</th>',
            '>Visa Expiry</th>',
            '>Deadline</th>',
            '>Comment</th>',
            '>Related Employer</th>',
            '>File Status</th>',
            '>Email reminder</th>',
            '>SMS reminder</th>',
            '>Phone reminder</th>',
            '>Outcome</th>',
            '>Decision Note</th>',
            '>Status</th>',
            '>Checklist sent</th>',
        ] as $removedColumn) {
            $this->assertStringNotContainsString($removedColumn, $blade);
        }

        $this->assertStringContainsString('id="filterForm"', $blade);
        $this->assertStringContainsString('name="search"', $blade);
        $this->assertStringContainsString('name="current_stage"', $blade);
        $this->assertStringContainsString('name="visa_subclass"', $blade);
        $this->assertStringContainsString('name="nominating_state"', $blade);
        $this->assertStringContainsString('name="handling_office"', $blade);
        $this->assertStringContainsString('name="migration_agent"', $blade);
        $this->assertStringContainsString('name="person_responsible"', $blade);
        $this->assertStringContainsString('name="person_assisting"', $blade);
        $this->assertStringContainsString('name="sort_by"', $blade);
        $this->assertStringContainsString('id="chips"', $blade);
        $this->assertStringContainsString('chipText', $blade);
        $this->assertStringContainsString('visibleChips', $controller);
        $this->assertStringContainsString('visaApplicationSheetChipCounts', $controller);
        $this->assertStringContainsString('sheetChipWasDefaulted', $controller);
        $this->assertStringContainsString('sheetChipWasDefaulted', $blade);
        $this->assertStringContainsString("'active' => 'All active'", (string) file_get_contents(base_path('app/Support/VisaApplicationSheetPresenter.php')));
        $this->assertStringContainsString("'closed' => 'Closed'", (string) file_get_contents(base_path('app/Support/VisaApplicationSheetPresenter.php')));
        $this->assertStringContainsString('id="resetFilters"', $blade);
        $this->assertStringContainsString('id="visa_per_page"', $blade);
        $this->assertStringContainsString('[10, 25, 50, 100, 200]', $blade);
        $this->assertStringContainsString('$rows->hasPages()', $blade);
        $this->assertStringContainsString('Person responsible, follow-up and next action can be edited in the sheet.', $blade);
        $this->assertStringContainsString('data-field="person_responsible"', $blade);
        $this->assertStringContainsString('data-field="follow_up"', $blade);
        $this->assertStringContainsString('data-field="next_action"', $blade);
        $this->assertStringContainsString('clients.sheets.visa-application.sheet-field', $blade);
        $this->assertStringContainsString("'tab' => 'workflow'", $blade);

        $this->assertStringContainsString("return view('crm.clients.sheets.visa-application-sheet'", $controller);
        $this->assertStringContainsString("return view('crm.clients.sheets.visa-type-sheet'", $controller);
        $this->assertStringContainsString("if (\$visaType === 'pr')", $controller);
        $this->assertStringContainsString('attachVisaApplicationSheetRows', $controller);
        $this->assertStringContainsString('applyVisaApplicationSheetFilters', $controller);
        $this->assertStringContainsString('$isPrVisaSheet', $controller);
        $this->assertStringContainsString('use ($search, $refAlias, $matterAlias, $config, $isPrVisaSheet)', $controller);
        $this->assertStringContainsString('StaffClientVisibility::canAccessClientOrLead', $controller);

        $this->assertStringContainsString('class="table', $legacySheet);
        $this->assertStringContainsString('<th class="pin-cell', $legacySheet);
        $this->assertStringNotContainsString('visa-application-sheet', $legacySheet);

        $this->assertTrue(Route::has('clients.sheets.visa-type'));
        $this->assertTrue(Route::has('clients.sheets.visa-application.sheet-field'));
        $this->assertTrue(Route::has('clients.sheets.visa-application.columns'));
        $this->assertTrue(Route::has('clients.sheets.visa-type.toggle-pin'));
        $this->assertTrue(Route::has('clients.sheets.visa-type.comment'));
        $this->assertTrue(Route::has('clients.sheets.visa-type.checklist-status'));
    }

    #[Test]
    public function other_visa_sheets_keep_the_shared_sheet_view(): void
    {
        $legacySheet = (string) file_get_contents(base_path('resources/views/crm/clients/sheets/visa-type-sheet.blade.php'));

        $this->assertStringContainsString('Need To Update', $legacySheet);
        $this->assertStringContainsString('Apply Filters', $legacySheet);
        $this->assertStringContainsString('name="assignee"', $legacySheet);
        $this->assertStringContainsString('Ongoing', $legacySheet);
        $this->assertStringContainsString('Lodged', $legacySheet);
        $this->assertStringContainsString('Checklist', $legacySheet);
        $this->assertStringContainsString('Discontinue', $legacySheet);
    }
}
