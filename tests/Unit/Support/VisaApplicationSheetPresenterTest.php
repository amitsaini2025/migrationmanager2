<?php

namespace Tests\Unit\Support;

use App\Support\VisaApplicationSheetPresenter;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VisaApplicationSheetPresenterTest extends TestCase
{
    #[Test]
    public function visa_label_prefers_workflow_subclass_then_matter_title(): void
    {
        $this->assertSame('190', VisaApplicationSheetPresenter::visaLabel(['sub' => '190'], '189 Skilled', 'si'));
        $this->assertSame('491', VisaApplicationSheetPresenter::visaLabel([], '491 - Skilled Work Regional', 'swr'));
        $this->assertSame('Not set', VisaApplicationSheetPresenter::visaLabel([], 'Unknown matter', null));
    }

    #[Test]
    public function nomination_display_covers_needed_and_not_needed_paths(): void
    {
        $this->assertSame('Not decided', VisaApplicationSheetPresenter::nominationLabel([]));
        $this->assertSame('Not needed', VisaApplicationSheetPresenter::nominationLabel(['nom' => 'Not needed']));
        $this->assertSame('Preparing', VisaApplicationSheetPresenter::nominationLabel(['nom' => 'Needed']));
        $this->assertSame('Approved', VisaApplicationSheetPresenter::nominationLabel(['nom' => 'Needed', 'nomResult' => 'Approved']));
        $this->assertSame('g', VisaApplicationSheetPresenter::nominationPill('Approved'));
        $this->assertSame('NSW, NSW-1', VisaApplicationSheetPresenter::nominationDetail([
            'nom' => 'Needed',
            'state' => 'NSW',
            'nomRef' => 'NSW-1',
        ]));
        $this->assertSame('', VisaApplicationSheetPresenter::nominationDetail(['nom' => 'Not needed', 'state' => 'NSW']));
    }

    #[Test]
    public function chips_keep_html_stage_groups_and_legacy_sheet_stages(): void
    {
        $this->assertSame(
            ['active', 'action', 'rfi', 'start', 'nom', 'lodge', 'wait', 'decided', 'closed'],
            array_keys(VisaApplicationSheetPresenter::chips())
        );
        $this->assertSame('All active', VisaApplicationSheetPresenter::chips()['active']);
        $this->assertSame('Closed', VisaApplicationSheetPresenter::chips()['closed']);
        $this->assertContains('Nomination Decision', VisaApplicationSheetPresenter::chipStages('start'));
        $this->assertContains('Checklist', VisaApplicationSheetPresenter::chipStages('start'));
        $this->assertContains('Nomination Preparation', VisaApplicationSheetPresenter::chipStages('nom'));
        $this->assertContains('Visa Application Lodged', VisaApplicationSheetPresenter::chipStages('lodge'));
        $this->assertNotContains('Visa Application Lodged', VisaApplicationSheetPresenter::chipStages('wait'));
        $this->assertContains('Awaiting Decision', VisaApplicationSheetPresenter::chipStages('wait'));
        $this->assertNotContains('File Closed', VisaApplicationSheetPresenter::chipStages('decided'));
        $this->assertContains('File Closed', VisaApplicationSheetPresenter::chipStages('closed'));
        $this->assertSame([], VisaApplicationSheetPresenter::chipStages('rfi'));
        $this->assertSame(
            [
                'active' => ['label' => 'All active', 'count' => 8],
                'action' => ['label' => 'Needs action', 'count' => 5],
                'rfi' => ['label' => 'Request open', 'count' => 0],
                'start' => ['label' => 'Onboarding', 'count' => 0],
                'nom' => ['label' => 'State nomination', 'count' => 0],
                'lodge' => ['label' => 'Visa to be lodged', 'count' => 0],
                'wait' => ['label' => 'Awaiting decision', 'count' => 0],
                'decided' => ['label' => 'Decision or closing', 'count' => 0],
                'closed' => ['label' => 'Closed', 'count' => 0],
            ],
            VisaApplicationSheetPresenter::visibleChips([
                'active' => 8,
                'action' => 5,
                'rfi' => 0,
                'closed' => 0,
            ])
        );
        $this->assertSame('All active (8)', VisaApplicationSheetPresenter::chipText('All active', 8));
        $this->assertSame('Closed (0)', VisaApplicationSheetPresenter::chipText('Closed', 0));
        $this->assertSame(['num', 'client'], VisaApplicationSheetPresenter::lockedTableColumns());
        $this->assertSame('Alert', VisaApplicationSheetPresenter::toggleableTableColumns()['alert']);
        $this->assertSame('Next action', VisaApplicationSheetPresenter::toggleableTableColumns()['next_action']);
        $this->assertCount(14, VisaApplicationSheetPresenter::toggleableTableColumns());
        $this->assertSame(
            ['alert', 'next_action'],
            VisaApplicationSheetPresenter::normalizeVisibleTableColumns(['alert', 'client', 'next_action', 'alert', 'unknown'])
        );
        $this->assertTrue(VisaApplicationSheetPresenter::isTableColumnVisible('client', []));
        $this->assertFalse(VisaApplicationSheetPresenter::isTableColumnVisible('alert', []));
        $this->assertTrue(VisaApplicationSheetPresenter::isTableColumnVisible('alert', ['alert']));
    }

    #[Test]
    public function dates_and_open_requests_are_safe_to_display(): void
    {
        $this->assertSame('', VisaApplicationSheetPresenter::isoDate(''));
        $this->assertSame('–', VisaApplicationSheetPresenter::displayDate(null));
        $this->assertSame('today', VisaApplicationSheetPresenter::inDays(Carbon::today()->toDateString()));

        $open = VisaApplicationSheetPresenter::openRequests([
            ['status' => 'Open', 'from' => 'State / territory', 'due_used' => 'not-a-date'],
            ['status' => 'Completed', 'from' => 'Department of Home Affairs', 'due_used' => '2026-01-01'],
        ]);

        $this->assertCount(1, $open);
        $this->assertSame('State', $open[0]['from']);
        $this->assertSame('Due date missing', $open[0]['due']);
        $this->assertSame(1, VisaApplicationSheetPresenter::pastRequestCount([
            ['status' => 'Open'],
            ['status' => 'Completed'],
        ]));
    }

    #[Test]
    public function decision_and_alert_summaries_match_sheet_pills(): void
    {
        $granted = VisaApplicationSheetPresenter::decision(['result' => 'Granted', 'resultDate' => '2026-12-01']);
        $this->assertSame('Granted', $granted['label']);
        $this->assertSame('g', $granted['pill']);
        $this->assertSame('01/12/2026', $granted['date']);

        $refused = VisaApplicationSheetPresenter::decision([], 'Refused');
        $this->assertSame('Refused', $refused['label']);
        $this->assertSame('r', $refused['pill']);

        $emptyAlert = VisaApplicationSheetPresenter::alertSummary([]);
        $this->assertSame('', $emptyAlert['label']);

        $urgent = VisaApplicationSheetPresenter::alertSummary([
            ['severity' => 3, 'text' => 'Follow-up due today', 'date' => '2026-12-30'],
            ['severity' => 2, 'text' => 'Lodge by soon', 'date' => '2027-01-10'],
        ]);
        $this->assertSame('Urgent', $urgent['label']);
        $this->assertSame('r', $urgent['pill']);
        $this->assertSame(1, $urgent['extra']);
        $this->assertSame('3 visa files', VisaApplicationSheetPresenter::listingCount(3));
        $this->assertSame('1 visa file', VisaApplicationSheetPresenter::listingCount(1));
        $this->assertSame(['189', '190', '491', '191'], VisaApplicationSheetPresenter::subclasses());
        $this->assertContains('NSW', VisaApplicationSheetPresenter::states());
        $this->assertSame('Most urgent', VisaApplicationSheetPresenter::sortOptions()['urgent']);
    }
}
