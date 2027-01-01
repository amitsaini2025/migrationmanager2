<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EoiRoiTabViewTest extends TestCase
{
    #[Test]
    public function eoi_tab_includes_alerts_workflow_and_updated_points_summary(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/crm/clients/tabs/eoi_roi.blade.php'));
        $js = (string) file_get_contents(base_path('public/js/clients/eoi-roi.js'));

        $this->assertStringContainsString('id="eoi-roi-alerts-section"', $blade);
        $this->assertStringContainsString('Workflow & Client Confirmation', $blade);
        $this->assertStringContainsString('id="workflow-section-compact"', $blade);
        $this->assertStringContainsString('Points Summary', $blade);
        $this->assertStringNotContainsString('points-inputs-form', $blade);
        $this->assertStringContainsString('Calculate for Subclass:', $blade);
        $this->assertTrue(
            strpos($blade, 'id="workflow-section-compact"') < strpos($blade, 'id="points-summary-section"'),
            'Workflow section should appear above Points Summary.'
        );
        $this->assertStringNotContainsString('Workflow Section - Compact Version inside form', $blade);
        $this->assertStringContainsString('btn-add-eoi', $blade);
        $this->assertStringContainsString('eoi-compose-modal', $blade);
        $this->assertStringContainsString('eoi-password', $blade);
        $this->assertStringContainsString("asset('js/clients/eoi-roi.js') }}?v={{ \\App\\Support\\ClientDetailTabs::publicAssetVersion('js/clients/eoi-roi.js')", $blade);

        $this->assertStringContainsString('/eoi-roi/alerts', $js);
        $this->assertStringContainsString('From 1 Jul 2027', $js);
        $this->assertStringContainsString('If lodged from 1 July 2027', $js);
        $this->assertMatchesRegularExpression(
            "/\\['age', 'Age'\\].*\\['english', 'English test'\\].*\\['australian_work_experience', 'Australian work experience'\\].*\\['overseas_work_experience', 'Overseas work experience'\\].*\\['education', 'Education'\\].*\\['australian_study', 'Australian study'\\].*\\['specialist_education', 'Specialist education'\\].*\\['professional_year', 'Professional Year'\\].*\\['naati_ccl', 'NAATI \\/ CCL'\\].*\\['regional_study', 'Regional study'\\].*\\['partner', 'Partner'\\].*\\['nomination', 'Nomination'\\]/s",
            $js
        );
        $this->assertStringContainsString('needs_reverification', $js);
        $this->assertStringContainsString('btn-open-workflow-tab', $js);
        $this->assertStringContainsString('Send to Client', $js);
        $this->assertStringContainsString('Verify EOI Details', $js);
        $this->assertStringContainsString('syncStandaloneWorkflow', $js);
        $this->assertStringContainsString('btn-resend-email', $js);
        $this->assertStringContainsString('btn-resolve-amendment', $js);
    }

    #[Test]
    public function calculated_points_text_stays_readable_on_the_white_eoi_form(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/crm/clients/tabs/eoi_roi.blade.php'));
        $customCss = (string) file_get_contents(base_path('public/css/custom.css'));

        $this->assertMatchesRegularExpression('/\.text-muted\s*\{[^}]*color:\s*#FFFFFF\s*!important;/s', $customCss);
        $this->assertStringContainsString('id="eoi-calculated-points"', $blade);
        $this->assertStringContainsString('class="eoi-calc-points text-muted"', $blade);
        $this->assertMatchesRegularExpression('/#eoi-calculated-points\s*\{[^}]*color:\s*#495057;/s', $blade);
        $this->assertStringContainsString('Use calculated', $blade);
        $this->assertStringContainsString('btn-use-calculated-points', $blade);
    }

    #[Test]
    public function eoi_compose_attachment_meta_stays_readable_on_the_light_modal(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/crm/clients/tabs/eoi_roi.blade.php'));
        $js = (string) file_get_contents(base_path('public/js/clients/eoi-roi.js'));
        $customCss = (string) file_get_contents(base_path('public/css/custom.css'));

        $this->assertMatchesRegularExpression('/\.text-muted\s*\{[^}]*color:\s*#FFFFFF\s*!important;/s', $customCss);
        $this->assertStringContainsString('#eoi-compose-modal .text-muted', $blade);
        $this->assertStringContainsString('#eoi-compose-modal #eoi-attachment-list .eoi-attachment-meta', $blade);
        $this->assertStringContainsString('color: #6c757d !important;', $blade);
        $this->assertStringContainsString('class="eoi-attachment-meta"', $js);
        $this->assertStringNotContainsString('<small class="text-muted">${doc.category}', $js);
    }

    #[Test]
    public function eoi_compose_modal_includes_email_only_drag_and_drop_upload(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/crm/clients/tabs/eoi_roi.blade.php'));
        $js = (string) file_get_contents(base_path('public/js/clients/eoi-roi.js'));
        $controller = (string) file_get_contents(base_path('app/Http/Controllers/CRM/ClientEoiRoiController.php'));

        $this->assertStringContainsString('id="eoi-email-dropzone"', $blade);
        $this->assertStringContainsString('Upload documents for this email only', $blade);
        $this->assertStringContainsString('They are not saved to Visa Documents.', $blade);
        $this->assertStringContainsString("formData.append('extra_attachments[]', file);", $js);
        $this->assertStringContainsString('processData: false', $js);
        $this->assertStringContainsString("'extra_attachments.*'", $controller);
        $this->assertStringContainsString("'extensions:'", $controller);
        $this->assertStringContainsString('EoiEmailUploadedAttachments::toMailAttachments', $controller);
        $this->assertStringContainsString('EOI confirmation email extra attachment upload failed', $controller);
        $this->assertStringContainsString('EoiEmailUploadedAttachments::uploadDiagnostics', $controller);
        $this->assertStringNotContainsString('Document::create', $controller);
    }
}
