<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Str;

class EoiRoiSheetPresenter
{
    /**
     * @return array{key: string, label: string, pill: string}
     */
    public static function workflow(?object $eoiRecord): array
    {
        if (! $eoiRecord) {
            return ['key' => 'draft', 'label' => 'Draft', 'pill' => ''];
        }

        if (! $eoiRecord->staff_verified) {
            return ['key' => 'pending_verification', 'label' => 'Pending Verification', 'pill' => 'a'];
        }

        if ($eoiRecord->staff_verified && ! $eoiRecord->confirmation_email_sent_at) {
            return ['key' => 'verified', 'label' => 'Verified - Ready to Send', 'pill' => 'b'];
        }

        if (($eoiRecord->client_confirmation_status ?? null) === 'confirmed') {
            return ['key' => 'completed', 'label' => 'Client Confirmed', 'pill' => 'g'];
        }

        if (($eoiRecord->client_confirmation_status ?? null) === 'amendment_requested') {
            return ['key' => 'amendment', 'label' => 'Amendment Requested', 'pill' => 'r'];
        }

        if (($eoiRecord->client_confirmation_status ?? null) === 'pending') {
            return ['key' => 'awaiting_client', 'label' => 'Awaiting Client Response', 'pill' => 'solid'];
        }

        return ['key' => 'unknown', 'label' => '—', 'pill' => ''];
    }

    /**
     * @return array{label: string, pill: string, text: string, extra: int}
     */
    public static function alert(?string $warningsText): array
    {
        $text = trim((string) $warningsText);
        if ($text === '') {
            return ['label' => '', 'pill' => '', 'text' => '', 'extra' => 0];
        }

        $urgent = (bool) preg_match('/expir|overdue|due today|loses/i', $text);

        return [
            'label' => $urgent ? 'Urgent' : 'Soon',
            'pill' => $urgent ? 'r' : 'a',
            'text' => $text,
            'extra' => 0,
        ];
    }

    /**
     * @param  list<array{severity?: int, text?: string}>  $alerts
     * @return array{label: string, pill: string, text: string, extra: int}
     */
    public static function alertFromList(array $alerts): array
    {
        if ($alerts === []) {
            return ['label' => '', 'pill' => '', 'text' => '', 'extra' => 0];
        }

        $first = $alerts[0];
        $severity = (int) ($first['severity'] ?? 0);

        return [
            'label' => match (true) {
                $severity >= 3 => 'Urgent',
                $severity === 2 => 'Soon',
                default => 'Check',
            },
            'pill' => match (true) {
                $severity >= 3 => 'r',
                $severity === 2 => 'a',
                default => 'b',
            },
            'text' => (string) ($first['text'] ?? ''),
            'extra' => max(0, count($alerts) - 1),
        ];
    }

    public static function roiDisplay(mixed $roi, mixed $roiRequired = null): string
    {
        $roi = trim((string) $roi);
        $required = trim((string) $roiRequired);

        if ($required === 'Required') {
            return $roi !== '' ? $roi : 'Pending';
        }

        if ($required === 'Not required') {
            return 'N/A';
        }

        return $roi !== '' ? $roi : 'Not set';
    }

    public static function calculatedPointsNote(mixed $calculated): string
    {
        $calculated = trim((string) $calculated);

        return $calculated !== '' ? 'Calculated '.$calculated : '';
    }

    public static function statusLabel(?string $status): string
    {
        $status = trim((string) $status);

        return $status !== '' ? Str::ucfirst(Str::lower($status)) : '';
    }

    /**
     * @param  list<mixed>|string|null  $states
     */
    public static function statesDisplay(mixed $states): string
    {
        if (is_string($states) && $states !== '') {
            $decoded = json_decode($states, true);
            $states = is_array($decoded) ? $decoded : [$states];
        }

        if (! is_array($states) || $states === []) {
            return '';
        }

        $labels = [];
        foreach ($states as $state) {
            $value = trim((string) $state);
            if ($value === '') {
                continue;
            }
            $labels[] = strtoupper($value) === 'FED' ? 'Federal' : $value;
        }

        return implode(', ', $labels);
    }

    public static function workflowStageLabel(?string $stageName): string
    {
        $name = trim((string) $stageName);
        if ($name === '') {
            return '—';
        }

        $index = array_search($name, EoiRoiWorkflowStages::htmlStageNames(), true);
        if ($index === false) {
            return $name;
        }

        return ($index + 1).'. '.$name;
    }

    public static function isNotEligible(mixed $workflowData): bool
    {
        if (is_string($workflowData) && $workflowData !== '') {
            $decoded = json_decode($workflowData, true);
            $workflowData = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($workflowData)) {
            return false;
        }

        if (! empty($workflowData['not_eligible'])) {
            return true;
        }

        $flag = $workflowData['ne'] ?? null;

        return is_array($flag) ? $flag !== [] : filled($flag);
    }

    public static function eoiRefDisplay(mixed $number): string
    {
        $number = trim((string) $number);

        return $number !== '' ? $number : 'No number';
    }

    public static function pointsDisplay(mixed $points): string
    {
        if ($points === null || $points === '') {
            return '–';
        }

        return (string) $points;
    }

    public static function officerName(?string $agentName, ?string $responsibleName): string
    {
        $agentName = trim((string) $agentName);
        if ($agentName !== '') {
            return $agentName;
        }

        $responsibleName = trim((string) $responsibleName);

        return $responsibleName !== '' ? $responsibleName : 'Unassigned';
    }

    public static function assigneeDisplay(mixed $value): string
    {
        $value = trim((string) $value);

        return $value !== '' ? $value : 'Not set';
    }

    public static function followUpDate(mixed $followUpActionDate, mixed $clientFollowUpDate): ?string
    {
        $date = $followUpActionDate ?: $clientFollowUpDate;
        if ($date === null || $date === '') {
            return null;
        }

        try {
            return Carbon::parse($date)->format('d/m/Y');
        } catch (\Throwable) {
            return null;
        }
    }

    public static function followUpInputDate(mixed $followUpActionDate, mixed $clientFollowUpDate): string
    {
        $date = $followUpActionDate ?: $clientFollowUpDate;
        if ($date === null || $date === '') {
            return '';
        }

        try {
            return Carbon::parse($date)->toDateString();
        } catch (\Throwable) {
            return '';
        }
    }

    public static function listingCount(int $clientFiles, int $eoiEntries): string
    {
        $fileLabel = $clientFiles === 1 ? 'client file' : 'client files';
        $entryLabel = $eoiEntries === 1 ? 'EOI entry' : 'EOI entries';

        return $clientFiles.' '.$fileLabel.', '.$eoiEntries.' '.$entryLabel;
    }

    public static function nextActionValue(?string $title, ?string $description): string
    {
        $title = trim((string) $title);
        if ($title !== '') {
            return $title;
        }

        return trim(strip_tags((string) $description));
    }

    public static function nextAction(?string $title, ?string $description): string
    {
        $title = trim((string) $title);
        if ($title !== '') {
            return $title;
        }

        $description = trim(strip_tags((string) $description));

        return $description !== '' ? Str::limit($description, 80) : '';
    }

    public static function statusPill(?string $status): string
    {
        return match (Str::lower((string) $status)) {
            'invited', 'nominated' => 'g',
            'submitted' => 'solid',
            'withdrawn', 'expired', 'rejected' => 'r',
            default => '',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function stages(): array
    {
        return [
            'draft' => 'Draft',
            'pending_verification' => 'Pending Verification',
            'verified' => 'Verified - Ready to Send',
            'awaiting_client' => 'Awaiting Client Response',
            'amendment' => 'Amendment Requested',
            'completed' => 'Client Confirmed',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function chips(): array
    {
        return [
            'active' => 'All active',
            'action' => 'Needs action',
            'monitor' => 'Awaiting invitation',
            'review' => 'Review or follow-up due',
            'points' => 'Points or verification',
            'invited' => 'Invited',
            'ne' => 'Not eligible',
            'closed' => 'Closed',
        ];
    }

    /**
     * @return list<string>
     */
    public static function closedStatuses(): array
    {
        return ['expired', 'withdrawn', 'rejected'];
    }

    /**
     * @return list<string>
     */
    public static function lockedTableColumns(): array
    {
        return ['num', 'client'];
    }

    /**
     * @return array<string, string>
     */
    public static function toggleableTableColumns(): array
    {
        return [
            'alert' => 'Alert',
            'eoi_ref' => 'EOI ref',
            'subclasses' => 'Subclass(es)',
            'states' => 'State(s)',
            'occupation' => 'Occupation',
            'points' => 'Points',
            'submission' => 'Submission',
            'roi' => 'ROI',
            'status' => 'Status',
            'workflow_stage' => 'Workflow stage',
            'handling_office' => 'Handling office',
            'migration_agent' => 'Migration agent',
            'person_assisting' => 'Person assisting',
            'follow_up' => 'Follow-up',
            'next_action' => 'Next action',
        ];
    }

    /**
     * @param  array<int, mixed>  $columns
     * @return list<string>
     */
    public static function normalizeVisibleTableColumns(array $columns): array
    {
        $allowed = array_keys(self::toggleableTableColumns());
        $normalized = [];
        foreach ($columns as $column) {
            if (is_string($column) && in_array($column, $allowed, true) && ! in_array($column, $normalized, true)) {
                $normalized[] = $column;
            }
        }

        return $normalized;
    }

    /**
     * @param  list<string>  $visibleColumns
     */
    public static function isTableColumnVisible(string $column, array $visibleColumns): bool
    {
        if (in_array($column, self::lockedTableColumns(), true)) {
            return true;
        }

        return in_array($column, $visibleColumns, true);
    }
}
