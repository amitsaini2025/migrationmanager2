<?php

namespace Tests\Unit;

use App\Support\EoiRoiSheetPresenter;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EoiRoiSheetPresenterTest extends TestCase
{
    #[Test]
    public function workflow_keeps_existing_confirmation_labels(): void
    {
        $this->assertSame('Draft', EoiRoiSheetPresenter::workflow(null)['label']);

        $pending = (object) [
            'staff_verified' => false,
            'confirmation_email_sent_at' => null,
            'client_confirmation_status' => null,
        ];
        $this->assertSame('Pending Verification', EoiRoiSheetPresenter::workflow($pending)['label']);

        $verified = (object) [
            'staff_verified' => true,
            'confirmation_email_sent_at' => null,
            'client_confirmation_status' => null,
        ];
        $this->assertSame('Verified - Ready to Send', EoiRoiSheetPresenter::workflow($verified)['label']);

        $confirmed = (object) [
            'staff_verified' => true,
            'confirmation_email_sent_at' => '2026-01-01 10:00:00',
            'client_confirmation_status' => 'confirmed',
        ];
        $this->assertSame('Client Confirmed', EoiRoiSheetPresenter::workflow($confirmed)['label']);
    }

    #[Test]
    public function officer_follow_up_and_next_action_use_existing_crm_values(): void
    {
        $this->assertSame('Asha Agent', EoiRoiSheetPresenter::officerName('Asha Agent', 'Other Staff'));
        $this->assertSame('Other Staff', EoiRoiSheetPresenter::officerName('  ', 'Other Staff'));
        $this->assertSame('Unassigned', EoiRoiSheetPresenter::officerName(null, null));
        $this->assertSame('Melbourne', EoiRoiSheetPresenter::assigneeDisplay('Melbourne'));
        $this->assertSame('Not set', EoiRoiSheetPresenter::assigneeDisplay('  '));
        $this->assertSame('Not set', EoiRoiSheetPresenter::assigneeDisplay(null));

        $this->assertSame('15/01/2026', EoiRoiSheetPresenter::followUpDate('2026-01-15', '2026-02-01'));
        $this->assertSame('01/02/2026', EoiRoiSheetPresenter::followUpDate(null, '2026-02-01'));
        $this->assertNull(EoiRoiSheetPresenter::followUpDate(null, null));

        $this->assertSame('Call client', EoiRoiSheetPresenter::nextAction('Call client', 'Ignored'));
        $this->assertSame('Chase documents', EoiRoiSheetPresenter::nextAction('', '<p>Chase documents</p>'));
        $this->assertSame('', EoiRoiSheetPresenter::nextAction('', ''));
        $this->assertSame('2026-01-15', EoiRoiSheetPresenter::followUpInputDate('2026-01-15', '2026-02-01'));
        $this->assertSame('7 client files, 8 EOI entries', EoiRoiSheetPresenter::listingCount(7, 8));
        $this->assertSame('1 client file, 1 EOI entry', EoiRoiSheetPresenter::listingCount(1, 1));
    }

    #[Test]
    public function alert_uses_existing_warning_text(): void
    {
        $empty = EoiRoiSheetPresenter::alert('');
        $this->assertSame('', $empty['text']);

        $alert = EoiRoiSheetPresenter::alert('English test expires soon');
        $this->assertSame('Urgent', $alert['label']);
        $this->assertSame('r', $alert['pill']);
        $this->assertSame('English test expires soon', $alert['text']);

        $soon = EoiRoiSheetPresenter::alert('Points details need review');
        $this->assertSame('Soon', $soon['label']);
        $this->assertSame('a', $soon['pill']);

        $this->assertSame('Not set', EoiRoiSheetPresenter::roiDisplay(null));
        $this->assertSame('E-318424', EoiRoiSheetPresenter::roiDisplay('E-318424'));
        $this->assertSame('Pending', EoiRoiSheetPresenter::roiDisplay('', 'Required'));
        $this->assertSame('N/A', EoiRoiSheetPresenter::roiDisplay('', 'Not required'));
        $this->assertSame('VIC-1', EoiRoiSheetPresenter::roiDisplay('VIC-1', 'Required'));
        $this->assertSame('No number', EoiRoiSheetPresenter::eoiRefDisplay(''));
        $this->assertSame('E0034671058', EoiRoiSheetPresenter::eoiRefDisplay('E0034671058'));
        $this->assertSame('–', EoiRoiSheetPresenter::pointsDisplay(null));
        $this->assertSame('85', EoiRoiSheetPresenter::pointsDisplay(85));
    }

    #[Test]
    public function sheet_filters_expose_html_stage_and_chip_labels(): void
    {
        $this->assertArrayHasKey('pending_verification', EoiRoiSheetPresenter::stages());
        $this->assertSame('All active', EoiRoiSheetPresenter::chips()['active']);
        $this->assertArrayNotHasKey('all', EoiRoiSheetPresenter::chips());
        $this->assertSame(
            ['All active', 'Needs action', 'Awaiting invitation', 'Review or follow-up due', 'Points or verification', 'Invited', 'Not eligible', 'Closed'],
            array_values(EoiRoiSheetPresenter::chips())
        );
        $this->assertContains('expired', EoiRoiSheetPresenter::closedStatuses());
    }

    #[Test]
    public function column_display_keeps_number_and_client_locked(): void
    {
        $this->assertSame(['num', 'client'], EoiRoiSheetPresenter::lockedTableColumns());
        $this->assertCount(15, EoiRoiSheetPresenter::toggleableTableColumns());
        $this->assertSame('Alert', EoiRoiSheetPresenter::toggleableTableColumns()['alert']);
        $this->assertSame('Next action', EoiRoiSheetPresenter::toggleableTableColumns()['next_action']);
        $this->assertArrayNotHasKey('client', EoiRoiSheetPresenter::toggleableTableColumns());

        $this->assertSame(
            ['alert', 'next_action'],
            EoiRoiSheetPresenter::normalizeVisibleTableColumns(['alert', 'client', 'next_action', 'alert', 'unknown', ['roi']])
        );
        $this->assertSame([], EoiRoiSheetPresenter::normalizeVisibleTableColumns([]));
        $this->assertTrue(EoiRoiSheetPresenter::isTableColumnVisible('num', []));
        $this->assertTrue(EoiRoiSheetPresenter::isTableColumnVisible('client', []));
        $this->assertFalse(EoiRoiSheetPresenter::isTableColumnVisible('alert', []));
        $this->assertTrue(EoiRoiSheetPresenter::isTableColumnVisible('alert', ['alert']));
    }

    #[Test]
    public function html_sheet_display_helpers_match_the_reference_labels(): void
    {
        $this->assertSame('8. Awaiting Invitation & Monitoring', EoiRoiSheetPresenter::workflowStageLabel('Awaiting Invitation & Monitoring'));
        $this->assertSame('Federal, VIC', EoiRoiSheetPresenter::statesDisplay(['FED', 'VIC']));
        $this->assertSame('Submitted', EoiRoiSheetPresenter::statusLabel('submitted'));
        $this->assertSame('Calculated 80 / 85', EoiRoiSheetPresenter::calculatedPointsNote('80 / 85'));
        $this->assertTrue(EoiRoiSheetPresenter::isNotEligible(['ne' => ['reason' => 'Points below requirement']]));
        $this->assertFalse(EoiRoiSheetPresenter::isNotEligible([]));

        $alert = EoiRoiSheetPresenter::alertFromList([
            ['severity' => 3, 'text' => 'Follow-up overdue'],
            ['severity' => 2, 'text' => 'English test expires soon'],
        ]);
        $this->assertSame('Urgent', $alert['label']);
        $this->assertSame('r', $alert['pill']);
        $this->assertSame(1, $alert['extra']);

        $check = EoiRoiSheetPresenter::alertFromList([
            ['severity' => 1, 'text' => 'Australian study check'],
        ]);
        $this->assertSame('Check', $check['label']);
        $this->assertSame('b', $check['pill']);
    }
}
