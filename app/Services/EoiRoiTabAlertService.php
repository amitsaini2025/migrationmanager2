<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\ClientEoiReference;
use App\Models\ClientPassportInformation;
use App\Models\ClientVisaCountry;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Schema;

class EoiRoiTabAlertService
{
    public function __construct(
        private PointsService $pointsService,
        private ExpireSubmittedEoisService $expireSubmittedEois,
        private EoiVerificationFingerprintService $fingerprint,
    ) {}

    /**
     * @return list<array{severity: int, key: string, text: string, tab: string, date: string}>
     */
    public function forClient(Admin $client): array
    {
        $this->loadClientContext($client);

        $alerts = [];
        $eois = $client->eoiReferences ?? collect();
        $today = Carbon::today();

        foreach ($eois as $eoi) {
            $this->addEoiAlerts($alerts, $client, $eoi, $today);
        }

        $live = $eois->filter(function (ClientEoiReference $eoi) {
            $status = $this->expireSubmittedEois->effectiveStatus($eoi->eoi_status, $eoi->EOI_submission_date);

            return in_array($status, [ClientEoiReference::STATUS_SUBMITTED, ClientEoiReference::STATUS_INVITED], true);
        });

        if ($live->isNotEmpty() && $eois->every(fn (ClientEoiReference $eoi) => ! $eoi->staff_verified)) {
            $this->push($alerts, 3, 'verify', 'EOI submitted without senior verification recorded', 'eoiroi');
        } elseif ($eois->contains(fn (ClientEoiReference $eoi) => $this->fingerprint->needsReverification($client, $eoi))) {
            $this->push($alerts, 3, 'verify', 'Points details changed since verification', 'eoiroi');
        }

        if ($live->isNotEmpty() && $this->hasNoSkillsAssessment($client)) {
            $this->push($alerts, 2, 'skills', 'No skills assessment recorded', 'personaldetails');
        }

        $this->addExpiryAlert($alerts, $this->latestEnglishExpiry($client), 'English test', 120, 'personaldetails');
        $this->addExpiryAlert($alerts, $this->skillsExpiry($client), 'Skills assessment', 120, 'personaldetails');
        $this->addExpiryAlert($alerts, $this->visaExpiry($client), 'Current visa', 120, 'personaldetails');
        $this->addExpiryAlert($alerts, $this->passportExpiry($client), 'Passport', 180, 'personaldetails');
        $this->addAgeAlerts($alerts, $client, $today);
        $this->addAustralianStudyAlert($alerts, $client);
        $this->addFollowUpAlert($alerts, $client, $today);

        usort($alerts, function (array $left, array $right) {
            return [$right['severity'], $left['date'] ?: '9999-12-31']
                <=> [$left['severity'], $right['date'] ?: '9999-12-31'];
        });

        return $alerts;
    }

    /**
     * @return array{stage_name: string|null, matter_id: int|null}
     */
    public function workflowContext(Admin $client): array
    {
        $matter = $client->relationLoaded('clientMatters')
            ? $client->clientMatters->sortByDesc('updated_at')->first()
            : $client->clientMatters()->with('workflowStage')->latest('updated_at')->first();

        if ($matter && ! $matter->relationLoaded('workflowStage')) {
            $matter->load('workflowStage');
        }

        return [
            'stage_name' => $matter?->workflowStage?->name,
            'matter_id' => $matter?->id,
        ];
    }

    private function loadClientContext(Admin $client): void
    {
        foreach (['eoiReferences', 'qualifications', 'experiences', 'testScores', 'occupations', 'partner', 'clientMatters'] as $relation) {
            if (! $client->relationLoaded($relation)) {
                $client->load($relation);
            }
        }

        if ($client->occupations instanceof EloquentCollection) {
            $client->occupations->loadMissing('anzscoOccupation');
        }

        if ($client->clientMatters instanceof EloquentCollection) {
            $client->clientMatters->loadMissing('workflowStage');
        }

        $client->testScores = $client->testScores ?? collect();
        $client->qualifications = $client->qualifications ?? collect();
        $client->experiences = $client->experiences ?? collect();
        $client->partner = $client->partner;
    }

    /**
     * @param  list<array{severity: int, key: string, text: string, tab: string, date: string}>  $alerts
     */
    private function addEoiAlerts(array &$alerts, Admin $client, ClientEoiReference $eoi, Carbon $today): void
    {
        $status = $this->expireSubmittedEois->effectiveStatus($eoi->eoi_status, $eoi->EOI_submission_date);
        $label = $eoi->EOI_number ?: ($eoi->formatted_states ?: 'EOI');

        if ($status === ClientEoiReference::STATUS_INVITED && $eoi->response_deadline) {
            $days = (int) $today->diffInDays($eoi->response_deadline->copy()->startOfDay(), false);
            $count = abs($days);
            $span = $count.' day'.($count === 1 ? '' : 's');
            $when = $days < 0 ? $span.' overdue' : ($days === 0 ? 'today' : 'in '.$span);
            $this->push(
                $alerts,
                $days <= 14 ? 3 : 2,
                'invite',
                $label.': invitation response due '.$when,
                'eoiroi',
                $eoi->response_deadline->toDateString()
            );
        } elseif ($status === ClientEoiReference::STATUS_INVITED && $eoi->eoi_invitation_date) {
            $this->push(
                $alerts,
                2,
                'invite',
                $label.': invitation recorded on '.$eoi->eoi_invitation_date->format('d/m/Y').'. Confirm the response deadline.',
                'eoiroi',
                $eoi->eoi_invitation_date->toDateString()
            );
        }

        if ($status === ClientEoiReference::STATUS_SUBMITTED && $eoi->EOI_submission_date) {
            $expiry = $eoi->EOI_submission_date->copy()->addYears(2);
            $this->addExpiryAlert($alerts, $expiry->toDateString(), $label.': EOI (2 years)', 90, 'eoiroi');
        }

        if (in_array($status, [ClientEoiReference::STATUS_SUBMITTED, ClientEoiReference::STATUS_INVITED], true)) {
            if ($eoi->EOI_point === null || $eoi->EOI_point === '') {
                $this->push($alerts, 3, 'points', $label.': submitted with no points recorded', 'eoiroi');
            }

            $subclasses = $this->subclassList($eoi);
            $needsRoi = filled($eoi->roi_required)
                ? $eoi->roi_required === ClientEoiReference::ROI_REQUIRED
                : collect($subclasses)->contains(fn (string $subclass) => in_array($subclass, ['190', '491'], true));
            if ($needsRoi && blank($eoi->EOI_ROI)) {
                $this->push($alerts, 2, 'roi', $label.': ROI reference not recorded', 'eoiroi');
            }
        }

        $mismatch = $this->pointsMismatch($client, $eoi);
        if ($mismatch !== null) {
            $this->push($alerts, 3, 'points', $label.': recorded '.$eoi->EOI_point.', calculated '.$mismatch, 'eoiroi');
        }
    }

    private function pointsMismatch(Admin $client, ClientEoiReference $eoi): ?string
    {
        if ($eoi->EOI_point === null || $eoi->EOI_point === '') {
            return null;
        }

        $subclasses = $this->subclassList($eoi);
        if ($subclasses === []) {
            return null;
        }

        $calculated = [];
        foreach ($subclasses as $subclass) {
            $result = $this->pointsService->compute($client, $subclass, 6);
            $calculated[] = (int) ($result['total'] ?? 0);
        }

        if (in_array((int) $eoi->EOI_point, $calculated, true)) {
            return null;
        }

        return implode(' / ', $calculated);
    }

    /**
     * @return list<string>
     */
    private function subclassList(ClientEoiReference $eoi): array
    {
        $subs = $eoi->eoi_subclasses;
        if (is_array($subs) && $subs !== []) {
            return array_values(array_map('strval', $subs));
        }

        return filled($eoi->EOI_subclass) ? [(string) $eoi->EOI_subclass] : [];
    }

    private function hasNoSkillsAssessment(Admin $client): bool
    {
        $occupations = $client->occupations ?? collect();
        if ($occupations->isEmpty()) {
            return true;
        }

        return $occupations->every(function ($occupation) {
            return blank($occupation->occ_reference_no) && blank($occupation->dates) && blank($occupation->skill_assessment);
        });
    }

    private function latestEnglishExpiry(Admin $client): ?string
    {
        $dates = ($client->testScores ?? collect())
            ->filter(fn ($test) => filled($test->test_date))
            ->map(fn ($test) => Carbon::parse($test->test_date)->addYears(3)->toDateString());

        return $dates->sort()->last();
    }

    private function skillsExpiry(Admin $client): ?string
    {
        $dates = ($client->occupations ?? collect())
            ->map(function ($occupation) {
                if (filled($occupation->expiry_dates)) {
                    return Carbon::parse($occupation->expiry_dates)->toDateString();
                }
                if (filled($occupation->dates)) {
                    return Carbon::parse($occupation->dates)->addYears(3)->toDateString();
                }

                return null;
            })
            ->filter()
            ->sort()
            ->values();

        return $dates->last();
    }

    private function visaExpiry(Admin $client): ?string
    {
        if (! Schema::hasTable('client_visa_countries')) {
            return null;
        }

        $visa = ClientVisaCountry::query()
            ->where('client_id', $client->id)
            ->whereNotNull('visa_expiry_date')
            ->orderByDesc('visa_expiry_date')
            ->first();

        return $visa?->visa_expiry_date ? Carbon::parse($visa->visa_expiry_date)->toDateString() : null;
    }

    private function passportExpiry(Admin $client): ?string
    {
        if (! Schema::hasTable('client_passport_informations')) {
            return null;
        }

        $passport = ClientPassportInformation::query()
            ->where('client_id', $client->id)
            ->whereNotNull('passport_expiry_date')
            ->orderByDesc('passport_expiry_date')
            ->first();

        return $passport?->passport_expiry_date
            ? Carbon::parse($passport->passport_expiry_date)->toDateString()
            : null;
    }

    /**
     * @param  list<array{severity: int, key: string, text: string, tab: string, date: string}>  $alerts
     */
    private function addExpiryAlert(array &$alerts, ?string $date, string $label, int $windowDays, string $tab): void
    {
        if (! $date) {
            return;
        }

        $days = Carbon::today()->diffInDays(Carbon::parse($date), false);
        if ($days > $windowDays) {
            return;
        }

        $when = $days < 0
            ? 'expired '.Carbon::parse($date)->format('d/m/Y')
            : ($days === 0 ? 'expires today' : 'expires in '.$days.' day'.($days === 1 ? '' : 's'));

        $this->push($alerts, $days <= 14 ? 3 : 2, 'expiry', $label.' '.$when, $tab, $date);
    }

    /**
     * @param  list<array{severity: int, key: string, text: string, tab: string, date: string}>  $alerts
     */
    private function addAgeAlerts(array &$alerts, Admin $client, Carbon $today): void
    {
        if (! $client->dob) {
            return;
        }

        foreach ([33 => '5', 40 => '10', 45 => 'all age'] as $age => $loss) {
            $birthday = Carbon::parse($client->dob)->addYears($age)->startOfDay();
            $days = $today->diffInDays($birthday, false);
            if ($days < 0 || $days > 180) {
                continue;
            }

            $when = $days === 0 ? 'today' : 'in '.$days.' day'.($days === 1 ? '' : 's');
            $this->push(
                $alerts,
                $days <= 30 ? 3 : 2,
                'age',
                'Turns '.$age.' '.$when.', loses '.$loss.' points',
                'personaldetails',
                $birthday->toDateString()
            );
        }
    }

    /**
     * @param  list<array{severity: int, key: string, text: string, tab: string, date: string}>  $alerts
     */
    private function addAustralianStudyAlert(array &$alerts, Admin $client): void
    {
        if ((int) ($client->australian_study ?? 0) === 1) {
            return;
        }

        $hasLongAustralianStudy = ($client->qualifications ?? collect())->contains(function ($qualification) {
            if (! preg_match('/austral/i', (string) ($qualification->country ?? ''))) {
                return false;
            }
            if (! preg_match('/Bachelor|Master|Doctor|Diploma|Trade/i', (string) ($qualification->level ?? ''))) {
                return false;
            }
            if (! $qualification->start_date || ! $qualification->finish_date) {
                return false;
            }

            return Carbon::parse($qualification->start_date)->diffInWeeks(Carbon::parse($qualification->finish_date)) >= 92;
        });

        if ($hasLongAustralianStudy) {
            $this->push(
                $alerts,
                1,
                'study',
                'Australian study of 92+ weeks on file but Australian study points set to No. Check if claimable',
                'personaldetails'
            );
        }
    }

    /**
     * @param  list<array{severity: int, key: string, text: string, tab: string, date: string}>  $alerts
     */
    private function addFollowUpAlert(array &$alerts, Admin $client, Carbon $today): void
    {
        if (! $client->followup_date) {
            return;
        }

        $followUp = Carbon::parse($client->followup_date)->startOfDay();
        $days = $today->diffInDays($followUp, false);
        if ($days > 0) {
            return;
        }

        $when = $days < 0 ? abs($days).' day'.(abs($days) === 1 ? '' : 's').' overdue' : 'due today';
        $this->push($alerts, $days < -7 ? 3 : 2, 'follow', 'Follow-up '.$when, 'workflow', $followUp->toDateString());
    }

    /**
     * @param  list<array{severity: int, key: string, text: string, tab: string, date: string}>  $alerts
     */
    private function push(array &$alerts, int $severity, string $key, string $text, string $tab, string $date = ''): void
    {
        $alerts[] = [
            'severity' => $severity,
            'key' => $key,
            'text' => $text,
            'tab' => $tab,
            'date' => $date,
        ];
    }
}
