<?php

namespace Tests\Unit;

use App\Models\ClientEoiReference;
use App\Support\EoiRoiFormRules;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EoiRoiFormRulesTest extends TestCase
{
    #[Test]
    public function draft_189_needs_no_number_date_or_state(): void
    {
        $this->assertSame([], EoiRoiFormRules::errors(['eoi_subclasses' => ['189'], 'eoi_status' => 'draft']));
    }

    #[Test]
    public function submitted_eoi_needs_number_and_submission_date(): void
    {
        $errors = EoiRoiFormRules::errors(['eoi_subclasses' => ['189'], 'eoi_status' => 'submitted']);

        $this->assertSame(['eoi_number', 'eoi_submission_date'], array_keys($errors));
        $this->assertSame([], EoiRoiFormRules::errors([
            'eoi_number' => 'E1',
            'eoi_subclasses' => ['189'],
            'eoi_submission_date' => '2026-12-01',
            'eoi_status' => 'submitted',
        ]));
    }

    #[Test]
    public function state_nominated_subclasses_need_an_australian_state(): void
    {
        $input = ['eoi_subclasses' => ['190'], 'eoi_states' => ['FED', 'Offshore']];

        $this->assertArrayHasKey('eoi_states', EoiRoiFormRules::errors($input));
        $this->assertSame([], EoiRoiFormRules::errors(['eoi_states' => ['WA', 'Offshore']] + $input));
        $this->assertSame([], EoiRoiFormRules::errors(['eoi_subclasses' => ['491-Family'], 'eoi_states' => []]));
    }

    #[Test]
    public function older_records_stay_editable_while_unchanged(): void
    {
        $existing = new ClientEoiReference([
            'EOI_number' => 'E1',
            'eoi_status' => 'submitted',
            'eoi_subclasses' => ['190'],
            'eoi_states' => ['FED'],
        ]);
        $input = ['eoi_number' => 'E1', 'eoi_status' => 'submitted', 'eoi_subclasses' => ['190'], 'eoi_states' => ['FED']];

        $this->assertSame([], EoiRoiFormRules::errors($input, $existing));
        $this->assertSame(
            ['eoi_submission_date', 'eoi_states'],
            array_keys(EoiRoiFormRules::errors(['eoi_status' => 'invited', 'eoi_subclasses' => ['491']] + $input, $existing)),
        );
    }

    #[Test]
    public function duplicate_check_applies_only_to_new_or_changed_numbers(): void
    {
        $existing = new ClientEoiReference(['EOI_number' => 'E123']);

        $this->assertTrue(EoiRoiFormRules::numberChanged('E123'));
        $this->assertTrue(EoiRoiFormRules::numberChanged('E999', $existing));
        $this->assertFalse(EoiRoiFormRules::numberChanged('e123 ', $existing));
        $this->assertFalse(EoiRoiFormRules::numberChanged(null, $existing));
    }

    #[Test]
    public function saved_state_order_is_preserved(): void
    {
        $existing = new ClientEoiReference(['eoi_states' => ['WA', 'VIC']]);

        $this->assertSame(['WA', 'VIC', 'ACT'], EoiRoiFormRules::orderedStates(['ACT', 'VIC', 'WA'], $existing));
        $this->assertSame([], EoiRoiFormRules::orderedStates(null, $existing));
    }

    #[Test]
    public function form_fields_follow_the_html_order(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/crm/clients/tabs/eoi_roi.blade.php'));
        preg_match_all('/name="([a-z_]+)(\[\])?"/', strstr($blade, 'id="eoi-delete-dialog"', true), $matches);

        $this->assertSame([
            'id', 'eoi_number', 'eoi_occupation', 'anzsco_occupation_id', 'anzsco_code',
            'eoi_subclasses', 'eoi_states',
            'eoi_points', 'eoi_submission_date', 'eoi_status',
            'roi_required', 'eoi_roi', 'roi_submitted_date',
            'invitation_type', 'eoi_invitation_date', 'response_deadline',
            'eoi_nomination_date', 'eoi_password',
        ], array_values(array_unique($matches[1])));
    }
}
