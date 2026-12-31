<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\ClientEoiPointsInput;
use App\Models\ClientEoiReference;
use App\Models\ClientSpouseDetail;
use App\Services\EoiVerificationFingerprintService;
use App\Services\PointsService;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PointsRulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function work_points_are_capped_at_twenty(): void
    {
        $breakdown = $this->breakdown($this->client(experiences: [
            $this->job('Australia', '2018-06-01', null),
            $this->job('India', '2016-12-01', '2021-06-01'),
        ]));

        $this->assertSame(20, $breakdown['australian_work_experience']['points']);
        $this->assertSame(0, $breakdown['overseas_work_experience']['points']);
        $this->assertStringContainsString('work capped at 20', $breakdown['overseas_work_experience']['detail']);
    }

    #[Test]
    public function overlapping_jobs_count_once_and_start_from_the_skilled_date(): void
    {
        $jobs = [
            $this->job('Australia', '2024-12-01', null),
            $this->job('Australia', '2025-01-01', '2026-01-01'),
        ];

        $this->assertEqualsWithDelta(2.0, $this->breakdown($this->client(experiences: $jobs))['australian_work_experience']['years'], 0.01);

        $client = $this->client(experiences: $jobs, inputs: ['skilled_from' => '2026-06-01']);
        $this->assertSame(0, $this->breakdown($client)['australian_work_experience']['points']);
    }

    #[Test]
    public function education_skips_unfinished_and_overseas_diploma_qualifications(): void
    {
        $this->assertSame(10, $this->education([
            $this->qualification('Masters Degree', 'Australia', '2027-06-01'),
            $this->qualification('Diploma', 'Australia'),
        ]));
        $this->assertSame(0, $this->education([$this->qualification('Advanced Diploma', 'India')]));
        $this->assertSame(10, $this->education([$this->qualification('Advanced Diploma', 'India'), $this->qualification('Diploma', 'Australia')]));
        $this->assertSame(10, $this->education([$this->qualification('Diploma', null)]));
        $this->assertSame(15, $this->education([$this->qualification('Bachelor Degree', 'India', '2020-01-01')]));
    }

    #[Test]
    public function missing_partner_details_give_no_points(): void
    {
        $this->assertSame([0, 0], $this->partnerPoints($this->client(marital: null)));
        $this->assertSame([0, 0], $this->partnerPoints($this->client(marital: 'Married')));
        $this->assertSame([10, 20], $this->partnerPoints($this->client(marital: 'Never Married')));
        $this->assertSame([10, 20], $this->partnerPoints($this->client(marital: 'Married', partner: $this->partner(['has_pr' => 1]))));
    }

    #[Test]
    public function partner_points_follow_applying_age_and_qualification(): void
    {
        $this->assertSame([5, 0], $this->partnerPoints($this->client('Married', partner: $this->partner())));
        $this->assertSame([0, 0], $this->partnerPoints($this->client('Married', partner: $this->partner(), inputs: ['partner_applying' => 'No'])));
        $this->assertSame([5, 10], $this->partnerPoints($this->client('Married', partner: $this->partner(), inputs: ['partner_qualification' => 'Doctorate'])));
        $this->assertSame([5, 0], $this->partnerPoints($this->client('Married', partner: $this->partner(['dob' => '1980-01-01']), inputs: ['partner_qualification' => 'Doctorate'])));

        $related = new Admin;
        $related->setRelation('qualifications', collect([$this->qualification('Masters Degree', 'India')]));
        $partner = $this->partner(['related_client_id' => 5]);
        $partner->setRelation('relatedClient', $related);
        $this->assertSame([5, 5], $this->partnerPoints($this->client('Married', partner: $partner)));
    }

    #[Test]
    public function fingerprint_changes_only_when_inputs_are_set(): void
    {
        $service = new EoiVerificationFingerprintService;
        $eoi = new ClientEoiReference;
        $base = $service->hashFor($this->client(), $eoi);

        $this->assertSame($base, $service->hashFor($this->client(inputs: ['skilled_from' => null]), $eoi));
        $this->assertNotSame($base, $service->hashFor($this->client(inputs: ['skilled_from' => '2020-01-01']), $eoi));
    }

    private function education(array $qualifications): int
    {
        return $this->breakdown($this->client(qualifications: $qualifications))['education']['points'];
    }

    private function partnerPoints(Admin $client): array
    {
        $partner = $this->breakdown($client)['partner'];

        return [$partner['points'], $partner['points_2027']];
    }

    private function breakdown(Admin $client): array
    {
        $service = new class extends PointsService
        {
            public function run(Admin $client): array
            {
                return $this->calculatePoints($client, '190', 6);
            }

            protected function getInvitationDate(Admin $client): Carbon
            {
                return Carbon::today();
            }
        };

        return $service->run($client)['breakdown'];
    }

    private function job(string $country, string $start, ?string $finish): object
    {
        return (object) ['relevant_experience' => 1, 'job_country' => $country, 'job_start_date' => $start, 'job_finish_date' => $finish];
    }

    private function qualification(string $level, ?string $country, ?string $finish = null): object
    {
        return (object) ['level' => $level, 'country' => $country, 'finish_date' => $finish];
    }

    private function partner(array $attributes = []): ClientSpouseDetail
    {
        return new ClientSpouseDetail($attributes + [
            'dob' => '1995-01-01',
            'spouse_has_english_score' => 1,
            'spouse_test_type' => 'IELTS',
            'spouse_test_date' => '2026-01-01',
            'spouse_listening_score' => 6,
            'spouse_reading_score' => 6,
            'spouse_writing_score' => 6,
            'spouse_speaking_score' => 6,
            'spouse_overall_score' => 6,
        ]);
    }

    private function client(?string $marital = 'Single', array $experiences = [], array $qualifications = [], ?ClientSpouseDetail $partner = null, ?array $inputs = null): Admin
    {
        $client = new Admin;
        $client->dob = '1995-01-01';
        $client->marital_status = $marital;
        $client->setRelation('experiences', collect($experiences));
        $client->setRelation('qualifications', collect($qualifications));
        $client->setRelation('occupations', collect());
        $client->setRelation('testScores', collect());
        $client->setRelation('partner', $partner);
        $client->setRelation('eoiPointsInput', $inputs === null ? null : new ClientEoiPointsInput($inputs));

        return $client;
    }
}
