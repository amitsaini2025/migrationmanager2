<?php

namespace Tests\Unit\Support;

use App\Models\Admin;
use App\Support\EoiRoiWorkflowPanel;
use App\Support\EoiRoiWorkflowStages;
use App\Support\WorkflowV2Display;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EoiRoiWorkflowPanelTest extends TestCase
{
    #[Test]
    public function eoi_html_stage_display_covers_all_twelve_stages(): void
    {
        $display = EoiRoiWorkflowStages::htmlStageDisplay();

        $this->assertSame(EoiRoiWorkflowStages::htmlStageNames(), array_keys($display));
        $this->assertSame('Team', EoiRoiWorkflowStages::htmlStageDisplayFor('Checklist & Initial Email Sent')['pending_from']);
        $this->assertSame('Case officer', EoiRoiWorkflowStages::htmlStageDisplayFor('EOI & ROI Preparation')['pending_from']);
        $this->assertTrue(EoiRoiWorkflowStages::htmlStageDisplayFor('File Closed')['file_note_section']);
        $this->assertNull(EoiRoiWorkflowStages::htmlStageDisplayFor('Checklist'));
    }

    #[Test]
    public function general_workflow_file_closed_does_not_use_eoi_stage_display(): void
    {
        $generalMatter = (object) ['workflow_id' => null];

        $this->assertNull(WorkflowV2Display::stageDisplayMeta('File Closed', $generalMatter));
        $this->assertNull(WorkflowV2Display::stageDisplayMeta('Ready to Close', $generalMatter));
    }

    #[Test]
    public function checklist_stage_asks_for_the_follow_up_date(): void
    {
        $client = new Admin;
        $client->followup_date = '2026-01-15';

        $fields = EoiRoiWorkflowPanel::fieldsForStage('Checklist & Initial Email Sent', $client, [], []);

        $this->assertCount(1, $fields);
        $this->assertSame('followup_date', $fields[0]['key']);
        $this->assertSame('Follow-up date', $fields[0]['label']);
        $this->assertSame('2026-01-15', $fields[0]['value']);
    }

    #[Test]
    public function workflow_tab_eoi_panel_markup_is_gated_to_eoi_layout(): void
    {
        $content = (string) file_get_contents(base_path('resources/views/crm/clients/tabs/partials/workflow-v2-content.blade.php'));
        $body = (string) file_get_contents(base_path('resources/views/crm/clients/tabs/partials/workflow-tab-body.blade.php'));
        $portal = (string) file_get_contents(base_path('resources/views/crm/clients/tabs/client_portal.blade.php'));
        $js = (string) file_get_contents(base_path('public/js/crm/clients/workflow-tab.js'));

        $this->assertStringContainsString('EoiRoiWorkflowPanel::forMatter', $body);
        $this->assertStringContainsString('data-eoi-layout', $content);
        $this->assertStringContainsString('id="workflow-v2-eoi-fields"', $content);
        $this->assertStringContainsString('Tasks and requests', $content);
        $this->assertStringContainsString('Activity history', $content);
        $this->assertStringContainsString('Complete stage', $content);
        $this->assertStringContainsString('Reopen this stage', $content);
        $this->assertStringNotContainsString('wfShowEoiLayout', $portal);
        $this->assertStringContainsString('function isEoiWorkflowLayout', $js);
        $this->assertStringContainsString('Complete all checks and fields', $js);
        $this->assertStringContainsString('Advance to next stage', $content);
    }
}
