<?php

namespace App\Support;

use Carbon\Carbon;

class VisaApplicationSheetPresenter
{
    /**
     * @return list<string>
     */
    public static function subclasses(): array
    {
        return ['189', '190', '491', '191'];
    }

    /**
     * @return list<string>
     */
    public static function states(): array
    {
        return ['ACT', 'NSW', 'NT', 'QLD', 'SA', 'TAS', 'VIC', 'WA'];
    }

    /**
     * @return array<string, string>
     */
    public static function chips(): array
    {
        return [
            'active' => 'All active',
            'action' => 'Needs action',
            'rfi' => 'Request open',
            'start' => 'Onboarding',
            'nom' => 'State nomination',
            'lodge' => 'Visa to be lodged',
            'wait' => 'Awaiting decision',
            'decided' => 'Decision or closing',
            'closed' => 'Closed',
        ];
    }

    /**
     * @return list<string>
     */
    public static function chipStages(string $chip): array
    {
        return match ($chip) {
            'start' => [
                'Nomination Decision',
                'Checklist',
                'Checklist & Initial Email Sent',
                'Cost Agreement, form 956 and First email Sent',
                'Cost Agreement, form 956 Received',
                'Agreement Signed & Payment Requested',
                'Pending documents and payment requested',
                'Documents & Payment Received',
                'Documents Completed and Preparing for Lodgement',
            ],
            'nom' => [
                'Nomination Preparation',
                'Nomination Senior Verification',
                'Nomination Submitted',
                'Awaiting Nomination Outcome',
            ],
            'lodge' => [
                'Visa Application Preparation',
                'Visa Senior Verification',
                'Verification: Payment, Service Agreement, Forms',
                'Ready for Lodgement/Draft Application sent for confirmation',
                'Draft Application confirmation received',
                'Visa Application Lodged',
            ],
            'wait' => [
                'Awaiting Decision',
                'Application Lodged',
                'Immi Request Received',
            ],
            'decided' => [
                'Decision Received',
                'Ready to Close',
            ],
            'closed' => [
                'File Closed',
            ],
            default => [],
        };
    }

    /**
     * @param  array<string, int>  $counts
     * @return array<string, array{label: string, count: int}>
     */
    public static function visibleChips(array $counts): array
    {
        $visible = [];
        foreach (self::chips() as $chipKey => $chipLabel) {
            $visible[$chipKey] = [
                'label' => $chipLabel,
                'count' => (int) ($counts[$chipKey] ?? 0),
            ];
        }

        return $visible;
    }

    public static function chipText(string $label, int $count): string
    {
        return $label.' ('.$count.')';
    }

    /**
     * @return array<string, string>
     */
    public static function sortOptions(): array
    {
        return [
            'urgent' => 'Most urgent',
            'name' => 'Client name',
            'stage' => 'Stage',
            'lodge' => 'Lodge-by date',
            'lodged' => 'Oldest lodgement',
            'follow' => 'Follow-up date',
        ];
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
            'visa' => 'Visa',
            'nomination' => 'Nomination',
            'lodge_by' => 'Lodge by',
            'visa_lodged' => 'Visa lodged',
            'information_request' => 'Information request',
            'decision' => 'Decision',
            'workflow_stage' => 'Workflow stage',
            'handling_office' => 'Handling office',
            'migration_agent' => 'Migration agent',
            'person_responsible' => 'Person responsible',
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
            $key = (string) $column;
            if (in_array($key, $allowed, true) && ! in_array($key, $normalized, true)) {
                $normalized[] = $key;
            }
        }

        return $normalized;
    }

    public static function isTableColumnVisible(string $column, array $visibleColumns): bool
    {
        if (in_array($column, self::lockedTableColumns(), true)) {
            return true;
        }

        return in_array($column, $visibleColumns, true);
    }

    /**
     * @param  array<string, mixed>  $workflowData
     */
    public static function visaLabel(array $workflowData, ?string $matterTitle = null, ?string $matterNick = null): string
    {
        $sub = trim((string) ($workflowData['sub'] ?? ''));
        if ($sub !== '') {
            return $sub;
        }

        $haystack = strtolower(trim(($matterTitle ?? '').' '.($matterNick ?? '')));
        foreach (['491', '191', '190', '189'] as $subclass) {
            if (str_contains($haystack, $subclass)) {
                return $subclass;
            }
        }

        return 'Not set';
    }

    /**
     * @param  array<string, mixed>  $workflowData
     */
    public static function nominationLabel(array $workflowData): string
    {
        $nom = trim((string) ($workflowData['nom'] ?? ''));
        if ($nom === '') {
            return 'Not decided';
        }
        if ($nom === 'Not needed') {
            return 'Not needed';
        }

        $result = trim((string) ($workflowData['nomResult'] ?? ''));

        return $result !== '' ? $result : 'Preparing';
    }

    public static function nominationPill(string $label): string
    {
        return match ($label) {
            'Approved' => 'g',
            'Submitted' => 'solid',
            'Refused', 'Withdrawn' => 'r',
            'Preparing' => 'a',
            default => '',
        };
    }

    /**
     * @param  array<string, mixed>  $workflowData
     */
    public static function nominationDetail(array $workflowData): string
    {
        if (($workflowData['nom'] ?? '') !== 'Needed') {
            return '';
        }

        return trim(implode(', ', array_filter([
            trim((string) ($workflowData['state'] ?? '')),
            trim((string) ($workflowData['nomRef'] ?? '')),
        ])));
    }

    public static function displayDate(mixed $value): string
    {
        $iso = self::isoDate($value);

        return $iso !== '' ? Carbon::parse($iso)->format('d/m/Y') : '–';
    }

    public static function isoDate(mixed $value): string
    {
        $value = trim((string) $value);
        if ($value === '' || $value === '0000-00-00') {
            return '';
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return '';
        }
    }

    public static function inDays(?string $isoDate): string
    {
        $isoDate = self::isoDate($isoDate);
        if ($isoDate === '') {
            return '';
        }

        $days = (int) Carbon::today()->diffInDays(Carbon::parse($isoDate)->startOfDay(), false);
        if ($days < 0) {
            $overdue = abs($days);

            return $overdue.' day'.($overdue === 1 ? '' : 's').' overdue';
        }
        if ($days === 0) {
            return 'today';
        }

        return 'in '.$days.' day'.($days === 1 ? '' : 's');
    }

    /**
     * @param  list<array{severity: int, text: string, date: string}>  $alerts
     * @return array{label: string, pill: string, text: string, extra: int}
     */
    public static function alertSummary(array $alerts): array
    {
        if ($alerts === []) {
            return ['label' => '', 'pill' => '', 'text' => '', 'extra' => 0];
        }

        $first = $alerts[0];
        $urgent = ((int) ($first['severity'] ?? 0)) >= 3;

        return [
            'label' => $urgent ? 'Urgent' : 'Soon',
            'pill' => $urgent ? 'r' : 'a',
            'text' => (string) ($first['text'] ?? ''),
            'extra' => max(0, count($alerts) - 1),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $requests
     * @return list<array{from: string, due: string, pill: string}>
     */
    public static function openRequests(array $requests): array
    {
        $open = [];
        foreach ($requests as $request) {
            if (($request['status'] ?? '') !== 'Open') {
                continue;
            }
            $due = self::isoDate($request['due_used'] ?? '');
            $dueSoon = $due === '' || (int) Carbon::today()->diffInDays(Carbon::parse($due)->startOfDay(), false) <= 7;
            $open[] = [
                'from' => str_contains(strtolower((string) ($request['from'] ?? '')), 'state') ? 'State' : 'Department',
                'due' => $due !== '' ? 'Due '.self::displayDate($due).', '.self::inDays($due) : 'Due date missing',
                'pill' => $dueSoon ? 'r' : 'a',
            ];
        }

        return $open;
    }

    /**
     * @param  list<array<string, mixed>>  $requests
     */
    public static function pastRequestCount(array $requests): int
    {
        return count(array_filter($requests, fn (array $request) => ($request['status'] ?? '') !== 'Open'));
    }

    /**
     * @param  array<string, mixed>  $workflowData
     * @return array{label: string, pill: string, date: string}
     */
    public static function decision(array $workflowData, mixed $fallbackOutcome = null): array
    {
        $result = trim((string) ($workflowData['result'] ?? $fallbackOutcome ?? ''));
        if ($result === '') {
            return ['label' => '', 'pill' => '', 'date' => ''];
        }

        return [
            'label' => $result,
            'pill' => $result === 'Granted' ? 'g' : 'r',
            'date' => self::isoDate($workflowData['resultDate'] ?? '') !== ''
                ? self::displayDate($workflowData['resultDate'] ?? '')
                : '',
        ];
    }

    public static function assigneeDisplay(mixed $name): string
    {
        $name = trim((string) $name);

        return $name !== '' ? $name : 'Not set';
    }

    public static function listingCount(int $total): string
    {
        return $total.' visa file'.($total === 1 ? '' : 's');
    }
}
