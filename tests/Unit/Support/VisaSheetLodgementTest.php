<?php

namespace Tests\Unit\Support;

use App\Support\VisaSheetLodgement;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VisaSheetLodgementTest extends TestCase
{
    /**
     * @return array<int, string>
     */
    private function lodgedStages(): array
    {
        return [
            'Application Lodged',
            'Immi Request Received',
            'Decision Received',
            'Ready to Close',
        ];
    }

    #[Test]
    public function lodged_stages_show_yes(): void
    {
        foreach ($this->lodgedStages() as $stage) {
            $this->assertSame('Yes', VisaSheetLodgement::label($stage, $this->lodgedStages()));
        }

        $this->assertSame('Yes', VisaSheetLodgement::label('  application lodged  ', $this->lodgedStages()));
    }

    #[Test]
    public function any_other_stage_shows_no(): void
    {
        $this->assertSame('No', VisaSheetLodgement::label('Checklist', $this->lodgedStages()));
        $this->assertSame('No', VisaSheetLodgement::label('Documents Completed and Preparing for Lodgement', $this->lodgedStages()));
        $this->assertSame('No', VisaSheetLodgement::label('', $this->lodgedStages()));
        $this->assertSame('No', VisaSheetLodgement::label(null, $this->lodgedStages()));
    }

    #[Test]
    public function lodgement_column_is_limited_to_tr_and_student_lodged_tabs(): void
    {
        $sheet = file_get_contents(resource_path('views/crm/clients/sheets/visa-type-sheet.blade.php'));
        $this->assertIsString($sheet);

        $this->assertStringContainsString(
            "\$showLodgementColumn = \$tab === 'lodged' && in_array(\$visaType, ['tr', 'student'], true);",
            $sheet
        );
        $this->assertStringContainsString('<th>Lodgement</th>', $sheet);
        $this->assertStringContainsString('VisaSheetLodgement::label', $sheet);
        $this->assertStringContainsString(
            "\$emptyColspan = \$tab === 'checklist' ? 12 : (\$tab === 'discontinue' ? 11 : 9);",
            $sheet
        );
    }
}
