<?php

namespace Tests\Unit\Support;

use App\Models\Admin;
use App\Support\VisaApplicationWorkflowPanel;
use App\Support\VisaApplicationWorkflowStages;
use App\Support\WorkflowV2Display;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VisaApplicationWorkflowPanelTest extends TestCase
{
    #[Test]
    public function html_checklist_and_display_cover_all_visa_application_stages(): void
    {
        $this->assertSame(
            VisaApplicationWorkflowStages::htmlStageNames(),
            array_keys(VisaApplicationWorkflowStages::htmlChecklistItems())
        );
        $this->assertSame(
            VisaApplicationWorkflowStages::htmlStageNames(),
            array_keys(VisaApplicationWorkflowStages::htmlStageDisplay())
        );
        $this->assertSame(
            ['Visa subclass and pathway confirmed', 'Nomination requirement confirmed'],
            VisaApplicationWorkflowStages::htmlChecklistItemsForStage('Nomination Decision')
        );
        $this->assertSame('Senior migration agent', VisaApplicationWorkflowStages::htmlStageDisplayFor('Nomination Decision')['pending_from']);
        $this->assertSame('Start', VisaApplicationWorkflowStages::groupHeading('Nomination Decision'));
        $this->assertSame('Part A: State nomination', VisaApplicationWorkflowStages::groupHeading('Nomination Preparation'));
        $this->assertSame('Part B: Visa application', VisaApplicationWorkflowStages::groupHeading('Visa Application Preparation'));
        $this->assertSame('Closure', VisaApplicationWorkflowStages::groupHeading('File Closed'));
    }

    #[Test]
    public function skilled_visa_defaults_hide_nomination_stages_for_189_and_191(): void
    {
        $this->assertSame('189', VisaApplicationWorkflowStages::subclassForMatterTypeId(31));
        $this->assertSame('190', VisaApplicationWorkflowStages::subclassForMatterTypeId(34));
        $this->assertSame('191', VisaApplicationWorkflowStages::subclassForMatterTypeId(117));
        $this->assertSame('491', VisaApplicationWorkflowStages::subclassForMatterTypeId(71));
        $this->assertSame('Not needed', VisaApplicationWorkflowStages::defaultNominationForMatterTypeId(31));
        $this->assertSame('Needed', VisaApplicationWorkflowStages::defaultNominationForMatterTypeId(34));
        $this->assertSame('Needed', VisaApplicationWorkflowStages::defaultNominationForMatterTypeId(71));
        $this->assertFalse(VisaApplicationWorkflowStages::isSkilledVisaMatterType(1));

        $visible189 = VisaApplicationWorkflowPanel::visibleStageNames(['sub' => '189', 'nom' => 'Not needed']);
        $this->assertNotContains('Nomination Preparation', $visible189);
        $this->assertContains('Visa Application Preparation', $visible189);

        $visible190 = VisaApplicationWorkflowPanel::visibleStageNames(['sub' => '190', 'nom' => 'Needed']);
        $this->assertContains('Nomination Preparation', $visible190);

        $visibleRefused = VisaApplicationWorkflowPanel::visibleStageNames([
            'sub' => '190',
            'nom' => 'Needed',
            'nomResult' => 'Refused',
        ]);
        $this->assertContains('Awaiting Nomination Outcome', $visibleRefused);
        $this->assertNotContains('Visa Application Preparation', $visibleRefused);
        $this->assertContains('Ready to Close', $visibleRefused);
    }

    #[Test]
    public function nomination_decision_asks_for_subclass_and_nomination(): void
    {
        $client = new Admin;
        $fields = VisaApplicationWorkflowPanel::fieldsForStage('Nomination Decision', $client, [
            'sub' => '190',
            'nom' => 'Needed',
            'state' => 'NSW',
        ]);

        $this->assertSame(['sub', 'nom', 'state'], array_column($fields, 'key'));
        $this->assertSame('190', $fields[0]['value']);
    }

    #[Test]
    public function awaiting_nomination_outcome_shows_approved_checklist_only_after_approval(): void
    {
        $this->assertSame([], VisaApplicationWorkflowPanel::visibleChecklistLabels('Awaiting Nomination Outcome', [
            'nom' => 'Needed',
        ]));
        $this->assertContains(
            'Nomination approval saved to file',
            VisaApplicationWorkflowPanel::visibleChecklistLabels('Awaiting Nomination Outcome', [
                'nom' => 'Needed',
                'nomResult' => 'Approved',
            ])
        );
        $this->assertContains(
            'Outcome letter saved to file',
            VisaApplicationWorkflowPanel::visibleChecklistLabels('Awaiting Nomination Outcome', [
                'nom' => 'Needed',
                'nomResult' => 'Refused',
            ])
        );
    }

    #[Test]
    public function subclass_191_skips_invitation_checklist_items(): void
    {
        $labels = VisaApplicationWorkflowPanel::visibleChecklistLabels('Visa Application Preparation', [
            'sub' => '191',
            'nom' => 'Not needed',
        ]);

        $this->assertNotContains('Invitation and lodge-by date checked', $labels);
        $this->assertContains('Visa application forms drafted', $labels);
    }

    #[Test]
    public function visa_layout_is_gated_to_the_workflow_tab_for_skilled_visa_matters(): void
    {
        $body = (string) file_get_contents(base_path('resources/views/crm/clients/tabs/partials/workflow-tab-body.blade.php'));
        $content = (string) file_get_contents(base_path('resources/views/crm/clients/tabs/partials/workflow-v2-content.blade.php'));
        $portal = (string) file_get_contents(base_path('resources/views/crm/clients/tabs/client_portal.blade.php'));
        $js = (string) file_get_contents(base_path('public/js/crm/clients/workflow-tab.js'));

        $this->assertStringContainsString('VisaApplicationWorkflowPanel::matterUsesVisaWorkflow', $body);
        $this->assertStringContainsString('id="workflow-v2-visa-summary"', $content);
        $this->assertStringContainsString('data-visa-layout', $content);
        $this->assertStringContainsString('id="workflow-v2-visa-tasks"', $content);
        $this->assertStringContainsString('id="workflow-v2-visa-history"', $content);
        $this->assertStringContainsString('Requests at other stages', $content);
        $this->assertStringContainsString('VisaApplicationWorkflowStages::groupHeading', $content);
        $this->assertStringNotContainsString('wfShowVisaLayout', $portal);
        $this->assertStringContainsString('function isVisaWorkflowLayout', $js);
        $this->assertStringContainsString('bindVisaWorkflowPanel', $js);
        $this->assertStringContainsString('renderVisaWorkflowRequests', $js);
    }

    #[Test]
    public function general_workflow_file_closed_does_not_use_visa_stage_display(): void
    {
        $generalMatter = (object) ['workflow_id' => null, 'sel_matter_id' => 31];

        $this->assertFalse(VisaApplicationWorkflowPanel::matterUsesVisaWorkflow($generalMatter));
        $this->assertNull(WorkflowV2Display::stageDisplayMeta('File Closed', $generalMatter));
    }

    #[Test]
    public function request_stages_and_task_types_match_the_html_design(): void
    {
        $this->assertSame(['Task', 'Document chase'], VisaApplicationWorkflowPanel::taskTypes());
        $this->assertSame('State / territory', VisaApplicationWorkflowPanel::requestSourceForStage('Nomination Submitted'));
        $this->assertSame('State / territory', VisaApplicationWorkflowPanel::requestSourceForStage('Awaiting Nomination Outcome'));
        $this->assertSame('Department of Home Affairs', VisaApplicationWorkflowPanel::requestSourceForStage('Visa Application Lodged'));
        $this->assertSame('Department of Home Affairs', VisaApplicationWorkflowPanel::requestSourceForStage('Awaiting Decision'));
        $this->assertNull(VisaApplicationWorkflowPanel::requestSourceForStage('Checklist & Initial Email Sent'));
        $this->assertFalse(VisaApplicationWorkflowPanel::requestIsComplete(
            ['save' => true, 'tell' => true, 'docs' => true, 'chk' => true, 'sub' => true, 'conf' => true],
            '2026-01-01',
            '2026-01-10',
            '',
            'None',
            ''
        ));
        $this->assertTrue(VisaApplicationWorkflowPanel::requestIsComplete(
            ['save' => true, 'tell' => true, 'docs' => true, 'chk' => true, 'sub' => true, 'conf' => true],
            '2026-01-01',
            '2026-01-10',
            '2026-01-08',
            'None',
            ''
        ));
    }

    #[Test]
    public function eoi_task_routes_stay_separate_from_visa_task_routes(): void
    {
        $routes = (string) file_get_contents(base_path('routes/client_portal.php'));
        $content = (string) file_get_contents(base_path('resources/views/crm/clients/tabs/partials/workflow-v2-content.blade.php'));

        $this->assertStringContainsString('clients.matter.eoi-workflow-task', $routes);
        $this->assertStringContainsString('clients.matter.visa-workflow-task', $routes);
        $this->assertStringContainsString('id="workflow-v2-eoi-tasks"', $content);
        $this->assertStringContainsString('id="workflow-v2-visa-tasks"', $content);
        $this->assertStringContainsString('wfShowEoiLayout', $content);
        $this->assertStringContainsString('wfShowVisaLayout', $content);
    }
}
