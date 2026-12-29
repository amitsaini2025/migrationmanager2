<?php

namespace Tests\Unit\Support;

use App\Support\EoiRoiWorkflowStages;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EoiRoiWorkflowStagesTest extends TestCase
{
    #[Test]
    public function html_stage_list_matches_the_approved_eoi_workflow(): void
    {
        $this->assertSame([
            'Checklist & Initial Email Sent',
            'Agreement Signed & Payment Requested',
            'Documents & Payment Received',
            'EOI & ROI Preparation',
            'Senior Agent Verification',
            'EOI Submitted',
            'ROI Submitted',
            'Awaiting Invitation & Monitoring',
            'Update Required',
            'Invitation Received',
            'Ready to Close',
            'File Closed',
        ], EoiRoiWorkflowStages::htmlStageNames());
    }

    #[Test]
    public function old_eoi_stages_map_onto_the_html_list(): void
    {
        $this->assertSame('Checklist & Initial Email Sent', EoiRoiWorkflowStages::mapOldEoiStageToHtml('Checklist & Initial Email Sent'));
        $this->assertSame('Agreement Signed & Payment Requested', EoiRoiWorkflowStages::mapOldEoiStageToHtml('Cost Agreement, form 956 Received'));
        $this->assertSame('EOI & ROI Preparation', EoiRoiWorkflowStages::mapOldEoiStageToHtml('EOI Draft Application sent for confirmation'));
        $this->assertSame('Senior Agent Verification', EoiRoiWorkflowStages::mapOldEoiStageToHtml('Verification: Payment, Service Agreement, Forms'));
        $this->assertSame('Awaiting Invitation & Monitoring', EoiRoiWorkflowStages::mapOldEoiStageToHtml('Application Lodged'));
        $this->assertSame('Update Required', EoiRoiWorkflowStages::mapOldEoiStageToHtml('Immi Request Received'));
        $this->assertSame('Invitation Received', EoiRoiWorkflowStages::mapOldEoiStageToHtml('Decision Received'));
        $this->assertSame('File Closed', EoiRoiWorkflowStages::mapOldEoiStageToHtml('File Closed'));
    }

    #[Test]
    public function foreign_workflow_files_map_back_to_their_own_stage_names(): void
    {
        $generalStages = [
            'Checklist',
            'Cost Agreement, form 956 and First email Sent1',
            'Application Lodged',
            'File Closed',
        ];

        $this->assertSame('Checklist', EoiRoiWorkflowStages::mapEoiStageOntoWorkflow('Checklist & Initial Email Sent', $generalStages));
        $this->assertSame('Cost Agreement, form 956 and First email Sent1', EoiRoiWorkflowStages::mapEoiStageOntoWorkflow('Cost Agreement, form 956 and First email Sent', $generalStages));
        $this->assertSame('Application Lodged', EoiRoiWorkflowStages::mapEoiStageOntoWorkflow('Application Lodged', $generalStages));
        $this->assertSame('File Closed', EoiRoiWorkflowStages::mapEoiStageOntoWorkflow('File Closed', $generalStages));
    }

    #[Test]
    public function eoi_workflow_stages_use_the_html_group_headings(): void
    {
        $this->assertTrue(EoiRoiWorkflowStages::isEoiRoiWorkflowName('EOI /ROI'));
        $this->assertFalse(EoiRoiWorkflowStages::isEoiRoiWorkflowName('General'));

        $this->assertSame('Client onboarding', EoiRoiWorkflowStages::groupHeading('Checklist & Initial Email Sent'));
        $this->assertSame('Preparation & verification', EoiRoiWorkflowStages::groupHeading('Senior Agent Verification'));
        $this->assertSame('Submission & monitoring', EoiRoiWorkflowStages::groupHeading('Awaiting Invitation & Monitoring'));
        $this->assertSame('Invitation & closure', EoiRoiWorkflowStages::groupHeading('File Closed'));
        $this->assertNull(EoiRoiWorkflowStages::groupHeading('Checklist'));
        $this->assertSame('Urgent', EoiRoiWorkflowStages::alertSeverityLabel(3));
        $this->assertSame('soon', EoiRoiWorkflowStages::alertSeverityClass(2));
    }

    #[Test]
    public function eoi_workflow_stages_use_the_html_checklist_items(): void
    {
        $items = EoiRoiWorkflowStages::htmlChecklistItems();

        $this->assertSame(EoiRoiWorkflowStages::htmlStageNames(), array_keys($items));
        $this->assertSame([
            'Document checklist sent',
            'Cost agreement sent',
            'First email sent',
            'Follow-up date recorded',
        ], EoiRoiWorkflowStages::htmlChecklistItemsForStage('Checklist & Initial Email Sent'));
        $this->assertSame([
            'Cost agreement signed by client',
            'Payment & outstanding documents requested',
        ], EoiRoiWorkflowStages::htmlChecklistItemsForStage('Agreement Signed & Payment Requested'));
        $this->assertSame(['EOI draft prepared'], EoiRoiWorkflowStages::htmlChecklistItemsForStage('EOI & ROI Preparation'));
        $this->assertContains('Senior approval recorded', EoiRoiWorkflowStages::htmlChecklistItemsForStage('Senior Agent Verification'));
        $this->assertContains('ROI submitted to state / territory', EoiRoiWorkflowStages::htmlChecklistItemsForStage('ROI Submitted'));
        $this->assertContains('Points and age changes checked', EoiRoiWorkflowStages::htmlChecklistItemsForStage('Awaiting Invitation & Monitoring'));
        $this->assertSame([], EoiRoiWorkflowStages::htmlChecklistItemsForStage('Checklist'));
        $this->assertSame(44, array_sum(array_map('count', $items)));
    }

    #[Test]
    public function workflow_tab_shows_eoi_alerts_and_group_headings(): void
    {
        $body = (string) file_get_contents(base_path('resources/views/crm/clients/tabs/partials/workflow-tab-body.blade.php'));
        $content = (string) file_get_contents(base_path('resources/views/crm/clients/tabs/partials/workflow-v2-content.blade.php'));

        $this->assertStringContainsString('EoiRoiTabAlertService', $body);
        $this->assertStringContainsString("'wfShowEoiLayout' => \$wfShowEoiLayout", $body);
        $this->assertStringContainsString('id="workflow-v2-eoi-alerts"', $content);
        $this->assertStringContainsString('workflow-v2-stage-group', $content);
        $this->assertStringContainsString('EoiRoiWorkflowStages::groupHeading', $content);
        $this->assertStringContainsString('id="workflow-v2-eoi-fields"', $content);
        $this->assertStringContainsString('Tasks and requests', $content);
    }
}
