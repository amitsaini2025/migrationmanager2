<?php

namespace Tests\Unit\Support;

use App\Support\VisaSheetLodgement;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VisaSheetLodgementTest extends TestCase
{
    #[Test]
    public function only_a_move_into_application_lodged_counts(): void
    {
        $this->assertTrue(VisaSheetLodgement::isMoveToApplicationLodged(
            'moved the stage from <b>Draft Application confirmation received</b> to <b>Application Lodged</b>'
        ));
        $this->assertTrue(VisaSheetLodgement::isMoveToApplicationLodged(
            '<p>Stage: <strong>Ready for Lodgement</strong> → <strong>Application Lodged</strong></p>'
        ));

        $this->assertFalse(VisaSheetLodgement::isMoveToApplicationLodged(
            'moved the stage from <b>Application Lodged</b> to <b>Immi Request Received</b>'
        ));
        $this->assertFalse(VisaSheetLodgement::isMoveToApplicationLodged(null));
    }

    #[Test]
    public function latest_matching_date_is_used_for_the_matter(): void
    {
        $logs = [
            (object) [
                'client_id' => 10,
                'subject' => 'HARM2500096 Stage: Draft Application confirmation received',
                'description' => 'moved the stage from <b>Draft Application confirmation received</b> to <b>Application Lodged</b>',
                'created_at' => '2026-12-19 10:00:00',
            ],
            (object) [
                'client_id' => 10,
                'subject' => 'HARM2500096 Stage: Ready for Lodgement',
                'description' => 'moved the stage from <b>Ready for Lodgement</b> to <b>Application Lodged</b>',
                'created_at' => '2026-11-01 09:00:00',
            ],
            (object) [
                'client_id' => 10,
                'subject' => 'OTHER1 Stage: Draft Application confirmation received',
                'description' => 'moved the stage from <b>Draft Application confirmation received</b> to <b>Application Lodged</b>',
                'created_at' => '2026-12-20 10:00:00',
            ],
        ];

        $this->assertSame(
            '2026-12-19 10:00:00',
            VisaSheetLodgement::latestDateForMatter($logs, 10, 'HARM2500096', 2)
        );
    }

    #[Test]
    public function a_log_without_a_matter_number_is_used_only_for_a_single_matter_client(): void
    {
        $log = (object) [
            'client_id' => 10,
            'subject' => 'Stage: Draft Application confirmation received',
            'description' => 'moved the stage from <b>Draft Application confirmation received</b> to <b>Application Lodged</b>',
            'created_at' => '2026-12-18 08:00:00',
        ];

        $this->assertTrue(VisaSheetLodgement::logBelongsToMatter($log, 'HARM2500096', 1));
        $this->assertFalse(VisaSheetLodgement::logBelongsToMatter($log, 'HARM2500096', 2));
        $this->assertNull(VisaSheetLodgement::latestDateForMatter([$log], 10, 'HARM2500096', 2));
    }

    #[Test]
    public function lodgement_date_column_is_limited_to_tr_and_student_lodged_tabs(): void
    {
        $sheet = file_get_contents(resource_path('views/crm/clients/sheets/visa-type-sheet.blade.php'));
        $this->assertIsString($sheet);

        $this->assertStringContainsString(
            "\$showLodgementColumn = \$tab === 'lodged' && in_array(\$visaType, ['tr', 'student'], true);",
            $sheet
        );
        $this->assertStringContainsString('<th>Lodgement Date</th>', $sheet);
        $this->assertStringContainsString('$row->lodgement_date', $sheet);
        $this->assertStringNotContainsString('VisaSheetLodgement::label', $sheet);
    }
}
