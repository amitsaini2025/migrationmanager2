<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\ClientEoiPointsInput;
use App\Models\ClientEoiReference;
use Illuminate\Support\Facades\Schema;

class EoiVerificationFingerprintService
{
    public function hashFor(Admin $client, ClientEoiReference $eoi): string
    {
        $payload = [
            'dob' => (string) ($client->dob ?? ''),
            'marital' => (string) ($client->marital_status ?? ''),
            'australian_study' => (string) ($client->australian_study ?? ''),
            'specialist_education' => (string) ($client->specialist_education ?? ''),
            'regional_study' => (string) ($client->regional_study ?? ''),
            'naati_test' => (string) ($client->naati_test ?? ''),
            'py_test' => (string) ($client->py_test ?? ''),
            'qualifications' => $this->qualificationPayload($client),
            'experiences' => $this->experiencePayload($client),
            'occupations' => $this->occupationPayload($client),
            'english' => $this->englishPayload($client),
            'partner' => $this->partnerPayload($client),
            'eoi' => [
                'occupation' => (string) ($eoi->EOI_occupation ?? ''),
                'anzsco' => (string) ($eoi->anzsco_occupation_id ?? ''),
                'subs' => $this->sortedList($eoi->eoi_subclasses ?? $eoi->EOI_subclass),
                'states' => $this->sortedList($eoi->eoi_states ?? $eoi->EOI_state),
                'points' => (string) ($eoi->EOI_point ?? ''),
            ],
        ];

        // Added only when set, so hashes stored before these inputs existed stay valid.
        $inputs = array_filter(ClientEoiPointsInput::valuesFor($client), fn (string $value) => $value !== '');
        if ($inputs !== []) {
            $payload['points_inputs'] = $inputs;
        }

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
    }

    public function needsReverification(Admin $client, ClientEoiReference $eoi): bool
    {
        if (! $eoi->staff_verified) {
            return false;
        }

        if ($this->hashColumnExists() && filled($eoi->verification_hash)) {
            return ! hash_equals((string) $eoi->verification_hash, $this->hashFor($client, $eoi));
        }

        if ($eoi->confirmation_date && $eoi->updated_at && $eoi->updated_at->gt($eoi->confirmation_date)) {
            return true;
        }

        return false;
    }

    public function storeHash(Admin $client, ClientEoiReference $eoi): void
    {
        if (! $this->hashColumnExists()) {
            return;
        }

        $eoi->verification_hash = $this->hashFor($client, $eoi);
    }

    public function hashColumnExists(): bool
    {
        return Schema::hasTable('client_eoi_references')
            && Schema::hasColumn('client_eoi_references', 'verification_hash');
    }

    /**
     * @return list<array<string, string>>
     */
    private function qualificationPayload(Admin $client): array
    {
        $rows = $client->qualifications ?? collect();

        return $rows->map(fn ($row) => [
            'level' => (string) ($row->level ?? ''),
            'name' => (string) ($row->name ?? ''),
            'country' => (string) ($row->country ?? ''),
            'start' => (string) ($row->start_date ?? ''),
            'finish' => (string) ($row->finish_date ?? ''),
        ])->sortBy(fn (array $row) => implode('|', $row))->values()->all();
    }

    /**
     * @return list<array<string, string>>
     */
    private function experiencePayload(Admin $client): array
    {
        $rows = $client->experiences ?? collect();

        return $rows->map(fn ($row) => [
            'title' => (string) ($row->job_title ?? ''),
            'country' => (string) ($row->job_country ?? ''),
            'start' => (string) ($row->job_start_date ?? ''),
            'finish' => (string) ($row->job_finish_date ?? ''),
            'relevant' => (string) ($row->relevant_experience ?? ''),
        ])->sortBy(fn (array $row) => implode('|', $row))->values()->all();
    }

    /**
     * @return list<array<string, string>>
     */
    private function occupationPayload(Admin $client): array
    {
        $rows = $client->occupations ?? collect();

        return $rows->map(fn ($row) => [
            'occupation' => (string) ($row->nomi_occupation ?? $row->skill_assessment ?? ''),
            'code' => (string) ($row->occupation_code ?? ''),
            'ref' => (string) ($row->occ_reference_no ?? ''),
            'date' => (string) ($row->dates ?? ''),
            'expiry' => (string) ($row->expiry_dates ?? ''),
        ])->sortBy(fn (array $row) => implode('|', $row))->values()->all();
    }

    /**
     * @return list<array<string, string>>
     */
    private function englishPayload(Admin $client): array
    {
        $rows = $client->testScores ?? collect();

        return $rows->map(fn ($row) => [
            'type' => (string) ($row->test_type ?? ''),
            'date' => (string) ($row->test_date ?? ''),
            'l' => (string) ($row->listening ?? ''),
            'r' => (string) ($row->reading ?? ''),
            'w' => (string) ($row->writing ?? ''),
            's' => (string) ($row->speaking ?? ''),
            'overall' => (string) ($row->overall_score ?? ''),
            'level' => (string) ($row->proficiency_level ?? ''),
        ])->sortBy(fn (array $row) => implode('|', $row))->values()->all();
    }

    /**
     * @return array<string, string>
     */
    private function partnerPayload(Admin $client): array
    {
        $partner = $client->partner;
        if (! $partner) {
            return [];
        }

        return [
            'citizen' => (string) ($partner->is_citizen ?? ''),
            'pr' => (string) ($partner->has_pr ?? ''),
            'skills' => (string) ($partner->spouse_has_skill_assessment ?? ''),
            'english' => (string) ($partner->spouse_has_english_score ?? ''),
            'dob' => (string) ($partner->dob ?? ''),
        ];
    }

    /**
     * @return list<string>
     */
    private function sortedList(mixed $value): array
    {
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        $items = array_values(array_filter(array_map('strval', $value), fn (string $item) => $item !== ''));
        sort($items);

        return $items;
    }
}
