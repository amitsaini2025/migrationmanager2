<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\ClientEoiPointsInput;
use App\Models\ClientQualification;
use Carbon\Carbon;

class Points2027Calculator
{
    /**
     * Attach 2027 points to an existing current-rules breakdown without changing current totals.
     *
     * @param  array<string, mixed>  $current
     * @return array{breakdown: array<string, mixed>, total_2027: int, total_2027_display: string}
     */
    public function apply(Admin $client, ?string $subclass, array $current): array
    {
        $breakdown = $current['breakdown'] ?? [];
        $nominationApplies = in_array($subclass, ['190', '491', '491-Family'], true);

        foreach ($breakdown as $category => $info) {
            $info = is_array($info) ? $info : [];
            if ($category === 'australian_work_experience' && isset($current['combined_work_years'])) {
                $info['combined_years'] = $current['combined_work_years'];
            }

            $breakdown[$category]['points_2027'] = $this->pointsForCategory(
                $client,
                $subclass,
                (string) $category,
                $info
            );
        }

        $knownTotal = 0;
        foreach ($breakdown as $info) {
            $value = $info['points_2027'] ?? 0;
            if (is_numeric($value)) {
                $knownTotal += (int) $value;
            }
        }

        return [
            'breakdown' => $breakdown,
            'total_2027' => $knownTotal,
            'total_2027_display' => $nominationApplies
                ? ($knownTotal + 5).'–'.($knownTotal + 25)
                : (string) $knownTotal,
        ];
    }

    /**
     * @param  array<string, mixed>  $info
     */
    private function pointsForCategory(Admin $client, ?string $subclass, string $category, array $info): int|string
    {
        return match ($category) {
            'age' => $this->agePoints($client),
            'english' => $this->englishPoints($info),
            'australian_work_experience' => $this->australianWorkPoints($client, $info),
            'overseas_work_experience' => 0,
            'education' => $this->educationPoints($info),
            'australian_study' => ((int) ($info['points'] ?? 0)) > 0 ? 5 : 0,
            'specialist_education' => 0,
            'professional_year' => 0,
            'regional_study' => $subclass === '189' ? 0 : (((int) ($info['points'] ?? 0)) > 0 ? 5 : 0),
            'naati_ccl' => ((int) ($info['points'] ?? 0)) > 0 ? 5 : 0,
            'partner' => $this->partnerPoints($client, $info),
            'nomination' => in_array($subclass, ['190', '491', '491-Family'], true) ? '5–25' : 0,
            default => (int) ($info['points'] ?? 0),
        };
    }

    private function agePoints(Admin $client): int
    {
        if (! $client->dob) {
            return 0;
        }

        $age = Carbon::parse($client->dob)->age;

        return match (true) {
            $age >= 45 => 0,
            $age >= 44 => 0,
            $age >= 42 => 4,
            $age >= 40 => 8,
            $age >= 37 => 16,
            $age >= 34 => 24,
            $age >= 30 => 32,
            $age >= 21 => 40,
            $age >= 18 => 35,
            default => 0,
        };
    }

    /**
     * @param  array<string, mixed>  $info
     */
    private function englishPoints(array $info): int
    {
        $level = strtolower((string) ($info['level'] ?? ''));

        return match (true) {
            str_contains($level, 'superior') => 40,
            str_contains($level, 'proficient') => 20,
            default => 0,
        };
    }

    /**
     * @param  array<string, mixed>  $info
     */
    private function australianWorkPoints(Admin $client, array $info): int
    {
        $auYears = (float) ($info['years'] ?? 0);
        $totalYears = isset($info['combined_years'])
            ? (float) $info['combined_years']
            : $auYears + $this->overseasYears($client);
        $totalMonths = (int) round($totalYears * 12);
        if ($totalMonths < 24) {
            return 0;
        }

        $skillLevel = $this->skillLevel($client);

        return match ($skillLevel) {
            1 => 20,
            2 => 10,
            default => 0,
        };
    }

    private function overseasYears(Admin $client): float
    {
        $experiences = $client->experiences ?? collect();
        $relevant = $experiences->where('relevant_experience', 1)->where('job_country', '!=', 'Australia');
        $totalDays = 0;
        $referenceDate = Carbon::today();
        $windowStart = $referenceDate->copy()->subYears(10);

        foreach ($relevant as $exp) {
            if (! $exp->job_start_date) {
                continue;
            }

            $start = Carbon::parse($exp->job_start_date);
            $end = $exp->job_finish_date ? Carbon::parse($exp->job_finish_date) : $referenceDate;
            if ($start->gt($referenceDate)) {
                continue;
            }

            $overlapStart = $start->max($windowStart);
            $overlapEnd = $end->min($referenceDate);
            if ($overlapStart->lt($overlapEnd)) {
                $totalDays += $overlapStart->diffInDays($overlapEnd);
            }
        }

        return round($totalDays / 365, 2);
    }

    /**
     * @param  array<string, mixed>  $info
     */
    private function educationPoints(array $info): int
    {
        $level = (string) ($info['detail'] ?? '');

        if ($level === '' || str_contains(strtolower($level), 'no qualification')) {
            return 0;
        }

        if (stripos($level, 'Doctorate') !== false || stripos($level, 'Doctoral') !== false || stripos($level, 'PhD') !== false) {
            return 50;
        }

        if (stripos($level, 'Graduate Certificate') !== false
            || stripos($level, 'Graduate Diploma') !== false
            || stripos($level, 'Bachelor') !== false
            || stripos($level, 'Masters') !== false
            || stripos($level, 'Master') !== false) {
            return 20;
        }

        if (stripos($level, 'Certificate IV') !== false
            || stripos($level, 'Certificate III') !== false
            || stripos($level, 'Advanced Diploma') !== false
            || stripos($level, 'Associate Degree') !== false
            || stripos($level, 'Diploma') !== false
            || stripos($level, 'Trade') !== false) {
            return 10;
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $info
     */
    private function partnerPoints(Admin $client, array $info): int
    {
        $category = (string) ($info['category'] ?? '');
        if (in_array($category, ['single', 'single_or_pr'], true)) {
            return 20;
        }

        if (in_array($category, ['missing', 'not_applying'], true)) {
            return 0;
        }

        $partner = $client->partner;
        if (! $partner) {
            return 0;
        }

        $partnerAge = 99;
        if (! empty($partner->dob)) {
            try {
                $partnerAge = Carbon::parse($partner->dob)->age;
            } catch (\Throwable) {
                $partnerAge = 99;
            }
        }

        if ($partnerAge >= 45) {
            return 0;
        }

        $englishPoints = 0;
        if (($partner->spouse_has_english_score ?? 0) == 1) {
            $englishService = new EnglishProficiencyService;
            $proficiency = $englishService->calculateProficiency(
                $partner->spouse_test_type ?? '',
                [
                    'listening' => $partner->spouse_listening_score ?? 0,
                    'reading' => $partner->spouse_reading_score ?? 0,
                    'writing' => $partner->spouse_writing_score ?? 0,
                    'speaking' => $partner->spouse_speaking_score ?? 0,
                    'overall' => $partner->spouse_overall_score ?? 0,
                ],
                $partner->spouse_test_date ?? null
            );
            $level = strtolower((string) ($proficiency['level'] ?? ''));
            $englishPoints = str_contains($level, 'superior') ? 10 : (str_contains($level, 'proficient') ? 5 : 0);
        }

        $qualPoints = match ($this->partnerQualification($client, $partner)) {
            'Doctorate' => 10,
            'Bachelor or higher' => 5,
            default => 0,
        };

        return min(20, $qualPoints + $englishPoints);
    }

    /**
     * The qualification chosen on the client edit page, otherwise the highest
     * finished qualification on the linked partner's client record.
     */
    public function partnerQualification(Admin $client, object $partner, bool $useChosen = true): ?string
    {
        if ($useChosen) {
            $chosen = ClientEoiPointsInput::valuesFor($client)['partner_qualification'];
            if ($chosen !== '') {
                return $chosen;
            }
        }

        $related = ! empty($partner->related_client_id) ? $partner->relatedClient : null;
        $levels = collect($related?->qualifications ?? [])
            ->filter(fn ($qual) => filled($qual->level) && ClientQualification::isFinished($qual))
            ->map(fn ($qual) => (string) $qual->level);

        if ($levels->isEmpty()) {
            return null;
        }
        if ($levels->contains(fn (string $level) => preg_match('/Doctor|PhD/i', $level))) {
            return 'Doctorate';
        }
        if ($levels->contains(fn (string $level) => preg_match('/Master|Bachelor|Graduate (Diploma|Certificate)/i', $level))) {
            return 'Bachelor or higher';
        }

        return 'Other';
    }

    private function skillLevel(Admin $client): ?int
    {
        $occupations = $client->occupations ?? collect();
        foreach ($occupations as $occupation) {
            $level = $occupation->anzscoOccupation->skill_level ?? null;
            if ($level) {
                return (int) $level;
            }
        }

        return null;
    }
}
