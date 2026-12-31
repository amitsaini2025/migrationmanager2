<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\ClientEoiReference;
use App\Services\EoiRoiTabAlertService;
use App\Services\EoiVerificationFingerprintService;
use App\Services\ExpireSubmittedEoisService;
use App\Services\Points2027Calculator;
use App\Services\PointsService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EoiRoiTabAlertServiceTest extends TestCase
{
    #[Test]
    public function it_flags_submitted_eoi_with_no_points_and_missing_verification(): void
    {
        $client = $this->clientWithEoi([
            'EOI_number' => 'EOI123',
            'EOI_point' => null,
            'eoi_status' => 'submitted',
            'EOI_submission_date' => now()->subDays(10)->toDateString(),
            'eoi_subclasses' => ['189'],
            'staff_verified' => false,
        ]);

        $alerts = $this->service()->forClient($client);
        $texts = array_column($alerts, 'text');

        $this->assertTrue(collect($texts)->contains(fn (string $text) => str_contains($text, 'submitted with no points recorded')));
        $this->assertTrue(collect($texts)->contains('EOI submitted without senior verification recorded'));
    }

    #[Test]
    public function it_uses_saved_roi_choice_and_response_deadline(): void
    {
        $client = $this->clientWithEoi([
            'EOI_number' => 'EOI123',
            'eoi_status' => 'invited',
            'eoi_subclasses' => ['190'],
            'eoi_invitation_date' => now()->subDays(2)->toDateString(),
            'response_deadline' => now()->addDays(10)->toDateString(),
            'roi_required' => 'Not required',
        ]);

        $texts = array_column($this->service()->forClient($client), 'text');

        $this->assertContains('EOI123: invitation response due in 10 days', $texts);
        $this->assertNotContains('EOI123: ROI reference not recorded', $texts);
    }

    #[Test]
    public function fingerprint_detects_changed_points_after_verification(): void
    {
        $client = new Admin;
        $client->dob = '1994-01-01';
        $client->marital_status = 'Single';
        $client->setRelation('qualifications', collect());
        $client->setRelation('experiences', collect());
        $client->setRelation('occupations', collect());
        $client->setRelation('testScores', collect());
        $client->setRelation('partner', null);

        $eoi = new ClientEoiReference;
        $eoi->EOI_occupation = '261313 Software Engineer';
        $eoi->eoi_subclasses = ['190'];
        $eoi->eoi_states = ['VIC'];
        $eoi->EOI_point = 80;
        $eoi->staff_verified = true;

        $service = new EoiVerificationFingerprintService;
        $originalHash = $service->hashFor($client, $eoi);
        $eoi->verification_hash = $originalHash;
        $eoi->EOI_point = 85;

        $this->assertNotSame($originalHash, $service->hashFor($client, $eoi));
    }

    /**
     * @param  array<string, mixed>  $eoiAttributes
     */
    private function clientWithEoi(array $eoiAttributes): Admin
    {
        $client = new Admin;
        $client->id = 99;
        $client->dob = now()->subYears(28)->toDateString();
        $client->australian_study = 1;
        $client->setRelation('qualifications', collect());
        $client->setRelation('experiences', collect());
        $client->setRelation('testScores', collect());
        $client->setRelation('occupations', collect());
        $client->setRelation('partner', null);
        $client->setRelation('clientMatters', collect());

        $eoi = new ClientEoiReference($eoiAttributes);
        $eoi->id = 1;
        $client->setRelation('eoiReferences', collect([$eoi]));

        return $client;
    }

    private function service(): EoiRoiTabAlertService
    {
        return new EoiRoiTabAlertService(
            new PointsService(new Points2027Calculator),
            new ExpireSubmittedEoisService,
            new EoiVerificationFingerprintService,
        );
    }
}
