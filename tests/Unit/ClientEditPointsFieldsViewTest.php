<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientEditPointsFieldsViewTest extends TestCase
{
    #[Test]
    public function client_edit_has_points_fields_in_occupation_and_partner_sections(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/crm/clients/edit.blade.php'));
        $js = (string) file_get_contents(base_path('public/js/clients/edit-client.js'));

        $this->assertStringContainsString('id="skilled-from"', $blade);
        $this->assertStringContainsString('name="skilled_from"', $blade);
        $this->assertStringContainsString('id="partner_applying"', $blade);
        $this->assertStringContainsString('id="partner_qualification"', $blade);
        $this->assertTrue(
            strpos($blade, 'id="occupationInfoSummary"') < strpos($blade, 'id="skilled-from"'),
            'Skilled from should sit in the Occupation and Skills section.'
        );
        $this->assertTrue(
            strpos($blade, 'id="partnerEoiInfoEdit"') < strpos($blade, 'id="partner_applying"'),
            'Partner applying should sit in the Partner EOI Information section.'
        );
        $this->assertStringContainsString("form.querySelector('#skilled-from')", $js);
        $this->assertStringContainsString("formData.append('partner_applying'", $js);
        $this->assertStringContainsString("formData.append('partner_qualification'", $js);
    }

    #[Test]
    public function points_summary_no_longer_shows_the_three_input_fields(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/crm/clients/tabs/eoi_roi.blade.php'));
        $js = (string) file_get_contents(base_path('public/js/clients/eoi-roi.js'));

        $this->assertStringNotContainsString('points-inputs-form', $blade);
        $this->assertStringNotContainsString('Skilled from (optional)', $blade);
        $this->assertStringNotContainsString('Partner applying?', $blade);
        $this->assertStringNotContainsString('Partner qualification (2027)', $blade);
        $this->assertStringContainsString('Calculate for Subclass:', $blade);
        $this->assertStringNotContainsString('points-inputs-form', $js);
        $this->assertStringNotContainsString('renderPointsInputs', $js);
    }
}
