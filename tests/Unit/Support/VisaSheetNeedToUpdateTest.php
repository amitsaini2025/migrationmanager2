<?php

namespace Tests\Unit\Support;

use App\Support\VisaSheetNeedToUpdate;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VisaSheetNeedToUpdateTest extends TestCase
{
    #[Test]
    public function options_include_pending_items_and_none_of_these(): void
    {
        $this->assertSame(
            [
                'skill_assessment' => 'Skill Assessment',
                'medical' => 'Medical',
                'afp' => 'AFP',
                'none' => 'None of these',
            ],
            VisaSheetNeedToUpdate::options()
        );
    }

    #[Test]
    public function more_than_one_pending_item_can_be_selected(): void
    {
        $this->assertSame(
            ['skill_assessment', 'medical', 'afp'],
            VisaSheetNeedToUpdate::normalize(['afp', 'skill_assessment', 'medical'])
        );
        $this->assertSame(
            'Skill Assessment, Medical, AFP',
            VisaSheetNeedToUpdate::labels(['skill_assessment', 'medical', 'afp'])
        );
    }

    #[Test]
    public function none_of_these_is_exclusive(): void
    {
        $this->assertSame(
            ['none'],
            VisaSheetNeedToUpdate::normalize(['medical', 'none', 'afp'])
        );
    }

    #[Test]
    public function empty_and_invalid_payloads_are_handled(): void
    {
        $this->assertSame([], VisaSheetNeedToUpdate::normalize(null));
        $this->assertSame([], VisaSheetNeedToUpdate::normalize([]));
        $this->assertSame([], VisaSheetNeedToUpdate::decode(null));
        $this->assertNull(VisaSheetNeedToUpdate::normalize(['passport']));
        $this->assertNull(VisaSheetNeedToUpdate::normalize('not-an-option'));
        $this->assertNull(VisaSheetNeedToUpdate::encode([]));
        $this->assertSame(
            ['medical'],
            VisaSheetNeedToUpdate::decode('["medical"]')
        );
    }

    #[Test]
    public function tr_sheet_shows_need_to_update_after_comment_only_when_enabled(): void
    {
        $sheet = file_get_contents(resource_path('views/crm/clients/sheets/visa-type-sheet.blade.php'));
        $this->assertIsString($sheet);

        $commentHeader = strpos($sheet, '<th>Comment</th>');
        $needToUpdateHeader = strpos($sheet, '<th>Need To Update</th>');
        $this->assertNotFalse($commentHeader);
        $this->assertNotFalse($needToUpdateHeader);
        $this->assertGreaterThan($commentHeader, $needToUpdateHeader);

        $this->assertStringContainsString('@if($showNeedToUpdateColumn)', $sheet);
        $this->assertStringContainsString('need-to-update-toggle', $sheet);
        $this->assertStringContainsString('need-to-update-checkbox', $sheet);
        $this->assertStringContainsString("e.target.closest('.need-to-update-toggle')", $sheet);
        $this->assertStringContainsString('openNeedToUpdateMenu($(toggle).closest(\'.need-to-update-cell\'))', $sheet);
        $this->assertStringNotContainsString("$(document).on('click', '.visa-sheet-page .need-to-update-toggle'", $sheet);
        $this->assertStringContainsString('$needToUpdateOptions as $needToUpdateKey => $needToUpdateOptionLabel', $sheet);
        $this->assertStringContainsString('<th>Comment</th>', $sheet);
        $this->assertStringContainsString("\$emptyColspan = \$tab === 'checklist' ? 12 : (\$tab === 'discontinue' ? 11 : 9);", $sheet);
        $this->assertStringContainsString('if ($showNeedToUpdateColumn)', $sheet);
        $this->assertStringContainsString('$emptyColspan++;', $sheet);
    }

    #[Test]
    public function need_to_update_is_limited_to_the_tr_sheet_config(): void
    {
        $tr = config('sheets.visa_types.tr');
        $this->assertIsArray($tr);
        $this->assertTrue((bool) ($tr['has_need_to_update'] ?? false));

        foreach (['visitor', 'student', 'pr', 'partner', 'parents', 'art-matters'] as $visaType) {
            $config = config('sheets.visa_types.'.$visaType, []);
            $this->assertFalse((bool) ($config['has_need_to_update'] ?? false), $visaType);
        }
    }
}
