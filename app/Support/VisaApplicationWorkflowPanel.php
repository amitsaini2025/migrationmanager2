<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\ClientMatter;
use App\Models\Staff;
use App\Models\VisaWorkflowHistory;
use App\Models\VisaWorkflowRequest;
use App\Models\VisaWorkflowTask;
use App\Models\Workflow;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class VisaApplicationWorkflowPanel
{
    /**
     * @return list<string>
     */
    public static function fieldKeys(): array
    {
        return [
            'sub',
            'nom',
            'state',
            'followUp',
            'nomDue',
            'nomBy',
            'nomRef',
            'nomDate',
            'nomResult',
            'nomOut',
            'invite',
            'lodgeBy',
            'after',
            'visaBy',
            'trn',
            'visaDate',
            'nextCheck',
            'result',
            'resultDate',
            'reviewDue',
            'person_responsible',
            'nextAction',
        ];
    }

    /**
     * @return list<string>
     */
    public static function taskTypes(): array
    {
        return ['Task', 'Document chase'];
    }

    /**
     * @return list<string>
     */
    public static function requestTypes(): array
    {
        return [
            'Further information',
            'Natural justice / adverse information',
            'Health',
            'Police / character',
            'Other',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function requestChecks(): array
    {
        return [
            'save' => 'Request saved to file',
            'tell' => 'Client notified of the request and due date',
            'docs' => 'Documents received from client',
            'chk' => 'Senior check completed',
            'sub' => 'Response submitted',
            'conf' => 'Submission confirmation saved',
        ];
    }

    /**
     * @return list<string>
     */
    public static function requestExtensions(): array
    {
        return ['None', 'Requested', 'Approved', 'Declined'];
    }

    public static function requestSourceForStage(string $stageName): ?string
    {
        return match (trim($stageName)) {
            'Nomination Submitted', 'Awaiting Nomination Outcome' => 'State / territory',
            'Visa Application Lodged', 'Awaiting Decision' => 'Department of Home Affairs',
            default => null,
        };
    }

    public static function stageAcceptsRequests(string $stageName): bool
    {
        return self::requestSourceForStage($stageName) !== null;
    }

    public static function recordHistory(object $matter, string $body): void
    {
        if (! Schema::hasTable('visa_workflow_histories') || trim($body) === '') {
            return;
        }

        if (! self::matterUsesVisaWorkflow($matter)) {
            return;
        }

        VisaWorkflowHistory::query()->create([
            'client_id' => (int) $matter->client_id,
            'client_matter_id' => (int) $matter->id,
            'body' => trim($body),
            'created_by' => Auth::guard('admin')->id(),
        ]);
    }

    public static function matterUsesVisaWorkflow(?object $matter): bool
    {
        if (! $matter || empty($matter->workflow_id) || empty($matter->sel_matter_id)) {
            return false;
        }

        if (! VisaApplicationWorkflowStages::isSkilledVisaMatterType((int) $matter->sel_matter_id)) {
            return false;
        }

        $name = Workflow::query()->where('id', $matter->workflow_id)->value('name');

        return VisaApplicationWorkflowStages::isVisaApplicationWorkflowName($name);
    }

    /**
     * @return array<string, mixed>
     */
    public static function workflowData(object $matter): array
    {
        $raw = $matter->visa_workflow_data ?? null;
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        return is_array($raw) ? $raw : [];
    }

    /**
     * @return array<string, mixed>
     */
    public static function resolvedData(object $matter, ?Admin $client = null): array
    {
        $data = self::workflowData($matter);
        $matterTypeId = isset($matter->sel_matter_id) ? (int) $matter->sel_matter_id : null;

        if (trim((string) ($data['sub'] ?? '')) === '') {
            $data['sub'] = VisaApplicationWorkflowStages::subclassForMatterTypeId($matterTypeId);
        }
        if (trim((string) ($data['nom'] ?? '')) === '') {
            $data['nom'] = VisaApplicationWorkflowStages::defaultNominationForMatterTypeId($matterTypeId);
        }
        if (trim((string) ($data['followUp'] ?? '')) === '' && $client && $client->followup_date) {
            $data['followUp'] = Carbon::parse($client->followup_date)->toDateString();
        }
        if (trim((string) ($data['visaDate'] ?? '')) === '' && ! empty($matter->lodgement_date)) {
            $data['visaDate'] = Carbon::parse($matter->lodgement_date)->toDateString();
        }
        if (empty($data['person_responsible']) && ! empty($matter->sel_person_responsible)) {
            $data['person_responsible'] = (int) $matter->sel_person_responsible;
        }

        return $data;
    }

    /**
     * @return array{
     *     workflow_data: array<string, mixed>,
     *     summary: array<string, mixed>,
     *     alerts: list<array{severity: int, text: string, date: string}>,
     *     fields_by_stage: array<string, list<array<string, mixed>>>,
     *     officers: list<array{id: int, name: string}>,
     *     visible_stage_names: list<string>,
     *     tasks: list<array<string, mixed>>,
     *     history: list<array{at: string, body: string}>,
     *     requests: list<array<string, mixed>>,
     *     task_types: list<string>,
     *     request_types: list<string>,
     *     request_checks: array<string, string>,
     *     request_extensions: list<string>,
     *     request_sources: array<string, string>,
     *     open_request_count: int
     * }
     */
    public static function forMatter(?object $matter, object $client, $allStages): array
    {
        $empty = [
            'workflow_data' => [],
            'summary' => [],
            'alerts' => [],
            'fields_by_stage' => [],
            'officers' => [],
            'visible_stage_names' => [],
            'tasks' => [],
            'history' => [],
            'requests' => [],
            'task_types' => self::taskTypes(),
            'request_types' => self::requestTypes(),
            'request_checks' => self::requestChecks(),
            'request_extensions' => self::requestExtensions(),
            'request_sources' => [],
            'open_request_count' => 0,
        ];

        if (! $matter || empty($matter->id) || empty($client->id) || ! self::matterUsesVisaWorkflow($matter)) {
            return $empty;
        }

        $clientModel = $client instanceof Admin
            ? $client
            : Admin::query()->find((int) $client->id);

        if (! $clientModel) {
            return $empty;
        }

        $workflowData = self::resolvedData($matter, $clientModel);
        $fieldsByStage = [];
        foreach ($allStages as $stage) {
            $stageName = (string) ($stage->name ?? '');
            $fieldsByStage[$stageName] = self::fieldsForStage($stageName, $clientModel, $workflowData);
        }

        $visible = self::visibleStageNames($workflowData);
        $currentStageName = '';
        foreach ($allStages as $stage) {
            if ((int) ($stage->id ?? 0) === (int) ($matter->workflow_stage_id ?? 0)) {
                $currentStageName = (string) ($stage->name ?? '');
                break;
            }
        }

        $tasks = self::tasksForMatter((int) $matter->id);
        $requests = self::requestsForMatter((int) $matter->id);
        $openRequestCount = self::openRequestCount($requests);

        return [
            'workflow_data' => $workflowData,
            'summary' => self::summary($matter, $workflowData, $openRequestCount),
            'alerts' => self::alerts($workflowData, $currentStageName, $requests, $tasks),
            'fields_by_stage' => $fieldsByStage,
            'officers' => self::officers(),
            'visible_stage_names' => $visible,
            'tasks' => $tasks,
            'history' => self::historyForMatter((int) $matter->id),
            'requests' => $requests,
            'task_types' => self::taskTypes(),
            'request_types' => self::requestTypes(),
            'request_checks' => self::requestChecks(),
            'request_extensions' => self::requestExtensions(),
            'request_sources' => self::requestSourcesByStage(),
            'open_request_count' => $openRequestCount,
        ];
    }

    /**
     * @param  array<string, mixed>  $workflowData
     * @return list<string>
     */
    public static function visibleStageNames(array $workflowData): array
    {
        $nomYes = self::nominationNeeded($workflowData);
        $nomEnd = self::nominationEnded($workflowData);

        return array_values(array_filter(
            VisaApplicationWorkflowStages::htmlStageNames(),
            function (string $stageName) use ($nomYes, $nomEnd) {
                $group = VisaApplicationWorkflowStages::groupHeading($stageName);
                if ($group === 'Part A: State nomination' && ! $nomYes) {
                    return false;
                }
                if ($group === 'Part B: Visa application' && $nomEnd) {
                    return false;
                }

                return true;
            }
        ));
    }

    /**
     * @param  Collection<int, object>  $allStages
     * @return Collection<int, object>
     */
    public static function visibleStages(object $matter, $allStages)
    {
        $visible = self::visibleStageNames(self::resolvedData($matter));
        $currentName = '';
        foreach ($allStages as $stage) {
            if ((int) ($stage->id ?? 0) === (int) ($matter->workflow_stage_id ?? 0)) {
                $currentName = (string) ($stage->name ?? '');
                break;
            }
        }

        return $allStages
            ->filter(function ($stage) use ($visible, $currentName) {
                $name = (string) ($stage->name ?? '');

                return in_array($name, $visible, true) || ($currentName !== '' && $name === $currentName);
            })
            ->values();
    }

    public static function nextVisibleStageName(object $matter, string $currentStageName): ?string
    {
        $visible = self::visibleStageNames(self::resolvedData($matter));
        $index = array_search($currentStageName, $visible, true);
        if ($index === false) {
            $all = VisaApplicationWorkflowStages::htmlStageNames();
            $currentIndex = array_search($currentStageName, $all, true);
            if ($currentIndex === false) {
                return null;
            }
            for ($i = $currentIndex + 1; $i < count($all); $i++) {
                if (in_array($all[$i], $visible, true)) {
                    return $all[$i];
                }
            }

            return null;
        }

        return $visible[$index + 1] ?? null;
    }

    public static function previousVisibleStageName(object $matter, string $currentStageName): ?string
    {
        $visible = self::visibleStageNames(self::resolvedData($matter));
        $index = array_search($currentStageName, $visible, true);
        if ($index === false || $index === 0) {
            return null;
        }

        return $visible[$index - 1] ?? null;
    }

    /**
     * @param  array<string, mixed>  $workflowData
     * @return list<string>
     */
    public static function visibleChecklistLabels(string $stageName, array $workflowData): array
    {
        $normalized = strtolower(trim($stageName));
        $labels = [];

        foreach (VisaApplicationWorkflowStages::htmlChecklistDefinitions() as $stage => $definitions) {
            if (strtolower(trim($stage)) !== $normalized) {
                continue;
            }
            foreach ($definitions as $definition) {
                if (self::checklistConditionMet($definition['when'] ?? null, $workflowData)) {
                    $labels[] = $definition['label'];
                }
            }
        }

        return $labels;
    }

    /**
     * @param  array<string, mixed>  $workflowData
     * @return list<array<string, mixed>>
     */
    public static function fieldsForStage(string $stageName, Admin $client, array $workflowData): array
    {
        $normalized = strtolower(trim($stageName));
        $fields = [];
        $nomYes = self::nominationNeeded($workflowData);
        $approved = (($workflowData['nomResult'] ?? '') === 'Approved');
        $nomEnd = self::nominationEnded($workflowData);
        $invited = (($workflowData['sub'] ?? '') !== '191');

        if ($normalized === 'nomination decision') {
            $fields[] = self::field('sub', 'Visa subclass', 'select', (string) ($workflowData['sub'] ?? ''), ['189', '190', '491', '191']);
            $fields[] = self::field('nom', 'State nomination', 'select', (string) ($workflowData['nom'] ?? ''), ['Needed', 'Not needed']);
            if ($nomYes) {
                $fields[] = self::field('state', 'Nominating state', 'select', (string) ($workflowData['state'] ?? ''), ['ACT', 'NSW', 'NT', 'QLD', 'SA', 'TAS', 'VIC', 'WA']);
            }
        }

        if ($normalized === 'checklist & initial email sent') {
            $fields[] = self::field('followUp', 'Follow-up date', 'date', (string) ($workflowData['followUp'] ?? ($client->followup_date ? Carbon::parse($client->followup_date)->toDateString() : '')));
        }

        if ($normalized === 'nomination preparation') {
            $fields[] = self::field('nomDue', 'State deadline', 'date', (string) ($workflowData['nomDue'] ?? ''));
        }

        if ($normalized === 'nomination senior verification') {
            $fields[] = self::field('nomBy', 'Verified by', 'select', (string) ($workflowData['nomBy'] ?? ''), self::officerNames());
        }

        if ($normalized === 'nomination submitted') {
            $fields[] = self::field('nomRef', 'Nomination reference', 'text', (string) ($workflowData['nomRef'] ?? ''));
            $fields[] = self::field('nomDate', 'Submission date', 'date', (string) ($workflowData['nomDate'] ?? ''));
        }

        if ($normalized === 'awaiting nomination outcome') {
            $fields[] = self::field('nomResult', 'Nomination outcome', 'select', (string) ($workflowData['nomResult'] ?? ''), ['Approved', 'Refused', 'Withdrawn']);
            if (trim((string) ($workflowData['nomResult'] ?? '')) !== '') {
                $fields[] = self::field('nomOut', 'Outcome date', 'date', (string) ($workflowData['nomOut'] ?? ''));
            }
            if ($approved) {
                $fields[] = self::field('invite', 'Invitation date', 'date', (string) ($workflowData['invite'] ?? ''));
                $fields[] = self::field('lodgeBy', 'Visa lodge-by date', 'date', (string) ($workflowData['lodgeBy'] ?? ''));
            }
            if ($nomEnd) {
                $fields[] = self::field('after', 'Next step', 'select', (string) ($workflowData['after'] ?? ''), ['Return to EOI / ROI workflow', 'Close file']);
            }
        }

        if ($normalized === 'visa application preparation' && $invited) {
            $fields[] = self::field('invite', 'Invitation date', 'date', (string) ($workflowData['invite'] ?? ''));
            $fields[] = self::field('lodgeBy', 'Visa lodge-by date', 'date', (string) ($workflowData['lodgeBy'] ?? ''));
        }

        if ($normalized === 'visa senior verification') {
            $fields[] = self::field('visaBy', 'Verified by', 'select', (string) ($workflowData['visaBy'] ?? ''), self::officerNames());
        }

        if ($normalized === 'visa application lodged') {
            $fields[] = self::field('trn', 'TRN / application reference', 'text', (string) ($workflowData['trn'] ?? ''));
            $fields[] = self::field('visaDate', 'Lodgement date', 'date', (string) ($workflowData['visaDate'] ?? ''));
        }

        if ($normalized === 'awaiting decision') {
            $fields[] = self::field('nextCheck', 'Next status check', 'date', (string) ($workflowData['nextCheck'] ?? ''));
        }

        if ($normalized === 'decision received') {
            $fields[] = self::field('result', 'Decision', 'select', (string) ($workflowData['result'] ?? ''), ['Granted', 'Refused', 'Withdrawn']);
            $fields[] = self::field('resultDate', 'Decision date', 'date', (string) ($workflowData['resultDate'] ?? ''));
            if (($workflowData['result'] ?? '') === 'Refused') {
                $fields[] = self::field('reviewDue', 'Review deadline (from decision letter)', 'date', (string) ($workflowData['reviewDue'] ?? ''));
            }
        }

        return $fields;
    }

    /**
     * @return list<string>
     */
    public static function missingRequiredFields(ClientMatter $matter, Admin $client, string $stageName): array
    {
        $workflowData = self::resolvedData($matter, $client);
        $missing = [];

        foreach (self::fieldsForStage($stageName, $client, $workflowData) as $field) {
            if (trim((string) ($field['value'] ?? '')) === '') {
                $missing[] = (string) ($field['label'] ?? 'Required field');
            }
        }

        if (self::stageAcceptsRequests($stageName) && self::openRequestCountForMatter((int) $matter->id) > 0) {
            $missing[] = 'Complete the open request first';
        }

        return $missing;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function saveFields(ClientMatter $matter, Admin $client, array $input): void
    {
        $workflowData = self::workflowData($matter);

        foreach (self::fieldKeys() as $key) {
            if (! array_key_exists($key, $input) || $key === 'person_responsible') {
                continue;
            }
            $workflowData[$key] = is_string($input[$key]) ? trim($input[$key]) : $input[$key];
        }

        if (array_key_exists('followUp', $input)) {
            $client->followup_date = filled($input['followUp'] ?? null) ? $input['followUp'] : null;
            $client->save();
        }

        if (array_key_exists('visaDate', $input) && Schema::hasColumn('client_matters', 'lodgement_date')) {
            $matter->lodgement_date = filled($input['visaDate'] ?? null) ? $input['visaDate'] : null;
        }

        if (array_key_exists('person_responsible', $input) && Schema::hasColumn('client_matters', 'sel_person_responsible')) {
            $matter->sel_person_responsible = filled($input['person_responsible'] ?? null)
                ? (int) $input['person_responsible']
                : null;
        }

        if (array_key_exists('result', $input) && Schema::hasColumn('client_matters', 'decision_outcome')) {
            $matter->decision_outcome = filled($input['result'] ?? null) ? $input['result'] : $matter->decision_outcome;
        }

        $matter->visa_workflow_data = $workflowData;
        $matter->save();
    }

    /**
     * @param  array<int, array{id: int|null, label: string, required: bool, done: bool}>  $rows
     * @return array{rows: list<array<string, mixed>>, outstanding: int}
     */
    public static function filterChecklistRows(object $matter, string $stageName, array $rows): array
    {
        $allowed = array_map('strtolower', self::visibleChecklistLabels($stageName, self::resolvedData($matter)));
        $filtered = [];
        $outstanding = 0;

        foreach ($rows as $row) {
            $label = strtolower(trim((string) ($row['label'] ?? '')));
            if ($label === '' || ! in_array($label, $allowed, true)) {
                continue;
            }
            $filtered[] = $row;
            if (! empty($row['required']) && empty($row['done'])) {
                $outstanding++;
            }
        }

        return ['rows' => $filtered, 'outstanding' => $outstanding];
    }

    /**
     * @param  array<string, mixed>  $workflowData
     * @return array<string, mixed>
     */
    private static function summary(object $matter, array $workflowData, int $openRequestCount = 0): array
    {
        $nom = (string) ($workflowData['nom'] ?? '');
        $nominationLabel = 'Not set';
        if ($nom === 'Needed') {
            $nominationLabel = trim(((string) ($workflowData['state'] ?? '')).' '.((string) ($workflowData['nomResult'] ?? 'needed')));
        } elseif ($nom === 'Not needed') {
            $nominationLabel = 'Not needed';
        }

        $responsibleId = (int) ($workflowData['person_responsible'] ?? $matter->sel_person_responsible ?? 0);
        $responsibleName = '';
        if ($responsibleId > 0) {
            $staff = Staff::query()->find($responsibleId);
            $responsibleName = $staff
                ? trim(($staff->first_name ?? '').' '.($staff->last_name ?? ''))
                : '';
        }

        return [
            'visa' => (string) ($workflowData['sub'] ?? '') ?: 'Not set',
            'nomination' => $nominationLabel !== '' ? $nominationLabel : 'Not set',
            'lodge_by' => self::displayDate((string) ($workflowData['lodgeBy'] ?? '')),
            'visa_lodged' => self::displayDate((string) ($workflowData['visaDate'] ?? '')),
            'follow_up' => self::displayDate((string) ($workflowData['followUp'] ?? '')),
            'open_requests' => (string) $openRequestCount,
            'person_responsible_id' => $responsibleId ?: '',
            'person_responsible' => $responsibleName !== '' ? $responsibleName : 'Unassigned',
        ];
    }

    /**
     * @param  array<string, mixed>  $workflowData
     * @param  list<array<string, mixed>>  $requests
     * @param  list<array<string, mixed>>  $tasks
     * @return list<array{severity: int, text: string, date: string}>
     */
    public static function alerts(array $workflowData, string $currentStageName, array $requests = [], array $tasks = []): array
    {
        $alerts = [];
        $today = Carbon::today();
        $stageOrder = array_flip(VisaApplicationWorkflowStages::htmlStageNames());
        $currentIndex = $stageOrder[$currentStageName] ?? null;
        if ($currentIndex === null) {
            foreach ($stageOrder as $stageName => $index) {
                if (strtolower(trim($stageName)) === strtolower(trim($currentStageName))) {
                    $currentIndex = $index;
                    break;
                }
            }
        }
        $nominationSubmittedIndex = $stageOrder['Nomination Submitted'] ?? null;
        $visaLodgedIndex = $stageOrder['Visa Application Lodged'] ?? null;

        $add = function (?string $date, string $label, int $soon, int $window) use (&$alerts, $today): void {
            if (! $date || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                return;
            }
            $days = $today->diffInDays(Carbon::parse($date)->startOfDay(), false);
            if ($days > $window) {
                return;
            }
            $when = $days < 0
                ? abs($days).' day'.(abs($days) === 1 ? '' : 's').' overdue'
                : ($days === 0 ? 'due today' : 'due in '.$days.' day'.($days === 1 ? '' : 's'));
            $alerts[] = [
                'severity' => $days <= $soon ? 3 : 2,
                'text' => $label.' '.$when,
                'date' => $date,
            ];
        };

        foreach ($requests as $requestRow) {
            if (($requestRow['status'] ?? '') !== 'Open') {
                continue;
            }
            $from = (string) ($requestRow['from'] ?? 'Request');
            $type = strtolower((string) ($requestRow['type'] ?? 'request'));
            $add((string) ($requestRow['due_used'] ?? ''), $from.' request ('.$type.'): response', 7, 999);
        }

        $nominationStillOpen = $nominationSubmittedIndex === null
            || $currentIndex === null
            || $currentIndex <= $nominationSubmittedIndex;
        if (self::nominationNeeded($workflowData) && $nominationStillOpen) {
            $add((string) ($workflowData['nomDue'] ?? ''), 'State nomination', 7, 30);
        }
        $visaLodgementStillOpen = $visaLodgedIndex === null
            || $currentIndex === null
            || $currentIndex <= $visaLodgedIndex;
        if (! self::nominationEnded($workflowData) && $visaLodgementStillOpen) {
            $add((string) ($workflowData['lodgeBy'] ?? ''), 'Visa lodgement', 14, 60);
        }
        $add((string) ($workflowData['followUp'] ?? ''), 'Follow-up', 0, 0);
        if (strtolower(trim($currentStageName)) === 'awaiting decision') {
            $add((string) ($workflowData['nextCheck'] ?? ''), 'Status check', 0, 3);
        }
        if (($workflowData['result'] ?? '') === 'Refused') {
            $add((string) ($workflowData['reviewDue'] ?? ''), 'Review application', 14, 60);
        }

        foreach ($tasks as $taskRow) {
            if (! empty($taskRow['is_done'])) {
                continue;
            }
            $dueIso = (string) ($taskRow['due_date_iso'] ?? '');
            $add($dueIso, ((string) ($taskRow['task_type'] ?? 'Task')).': '.((string) ($taskRow['title'] ?? '')).',', 0, 7);
        }

        usort($alerts, function (array $left, array $right) {
            return [$right['severity'], $left['date']] <=> [$left['severity'], $right['date']];
        });

        return $alerts;
    }

    /**
     * @param  array<string, mixed>  $workflowData
     */
    private static function nominationNeeded(array $workflowData): bool
    {
        return ($workflowData['nom'] ?? '') !== 'Not needed';
    }

    /**
     * @param  array<string, mixed>  $workflowData
     */
    private static function nominationEnded(array $workflowData): bool
    {
        return self::nominationNeeded($workflowData)
            && in_array((string) ($workflowData['nomResult'] ?? ''), ['Refused', 'Withdrawn'], true);
    }

    /**
     * @param  array<string, mixed>  $workflowData
     */
    private static function checklistConditionMet(?string $when, array $workflowData): bool
    {
        if ($when === null || $when === '') {
            return true;
        }

        return match ($when) {
            'approved' => ($workflowData['nomResult'] ?? '') === 'Approved',
            'nom_end' => self::nominationEnded($workflowData),
            'invited' => ($workflowData['sub'] ?? '') !== '191',
            'granted' => ($workflowData['result'] ?? '') === 'Granted',
            'refused' => ($workflowData['result'] ?? '') === 'Refused',
            'reopen_eoi' => self::nominationEnded($workflowData)
                && ($workflowData['after'] ?? '') === 'Return to EOI / ROI workflow',
            default => true,
        };
    }

    private static function displayDate(string $value): string
    {
        if ($value === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            return 'Not set';
        }

        return Carbon::parse($value)->format('d/m/Y');
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private static function officers(): array
    {
        return Staff::query()
            ->active()
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name'])
            ->map(fn (Staff $staff) => [
                'id' => (int) $staff->id,
                'name' => trim(($staff->first_name ?? '').' '.($staff->last_name ?? '')),
            ])
            ->filter(fn (array $officer) => $officer['name'] !== '')
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private static function officerNames(): array
    {
        return array_values(array_map(fn (array $officer) => $officer['name'], self::officers()));
    }

    /**
     * @param  list<string>|array<string, string>  $options
     * @return array<string, mixed>
     */
    private static function field(string $key, string $label, string $type, string $value, array $options = []): array
    {
        return [
            'kind' => 'field',
            'key' => $key,
            'label' => $label,
            'type' => $type,
            'value' => $value,
            'options' => $options,
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function requestSourcesByStage(): array
    {
        $sources = [];
        foreach (VisaApplicationWorkflowStages::htmlStageNames() as $stageName) {
            $source = self::requestSourceForStage($stageName);
            if ($source !== null) {
                $sources[$stageName] = $source;
            }
        }

        return $sources;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function tasksForMatter(int $matterId): array
    {
        if (! Schema::hasTable('visa_workflow_tasks')) {
            return [];
        }

        return VisaWorkflowTask::query()
            ->with('officer')
            ->where('client_matter_id', $matterId)
            ->orderBy('is_done')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(function (VisaWorkflowTask $task) {
                $officer = $task->officer
                    ? trim(($task->officer->first_name ?? '').' '.($task->officer->last_name ?? ''))
                    : '';

                return [
                    'id' => (int) $task->id,
                    'title' => (string) $task->title,
                    'task_type' => (string) $task->task_type,
                    'due_date' => $task->due_date ? $task->due_date->format('d/m/Y') : '',
                    'due_date_iso' => $task->due_date ? $task->due_date->toDateString() : '',
                    'officer' => $officer,
                    'is_done' => (bool) $task->is_done,
                ];
            })
            ->all();
    }

    /**
     * @return list<array{at: string, body: string}>
     */
    public static function historyForMatter(int $matterId): array
    {
        if (! Schema::hasTable('visa_workflow_histories')) {
            return [];
        }

        return VisaWorkflowHistory::query()
            ->where('client_matter_id', $matterId)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (VisaWorkflowHistory $row) => [
                'at' => optional($row->created_at)?->format('d/m/Y, g:i a') ?? '',
                'body' => (string) $row->body,
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function requestsForMatter(int $matterId): array
    {
        if (! Schema::hasTable('visa_workflow_requests')) {
            return [];
        }

        return VisaWorkflowRequest::query()
            ->where('client_matter_id', $matterId)
            ->orderBy('id')
            ->get()
            ->map(fn (VisaWorkflowRequest $request) => self::requestPayload($request))
            ->all();
    }

    public static function openRequestCountForMatter(int $matterId): int
    {
        if (! Schema::hasTable('visa_workflow_requests')) {
            return 0;
        }

        return VisaWorkflowRequest::query()
            ->where('client_matter_id', $matterId)
            ->where('status', 'Open')
            ->count();
    }

    /**
     * @param  list<array<string, mixed>>  $requests
     */
    public static function openRequestCount(array $requests): int
    {
        return count(array_filter($requests, fn (array $request) => ($request['status'] ?? '') === 'Open'));
    }

    /**
     * @return array<string, mixed>
     */
    public static function requestPayload(VisaWorkflowRequest $request): array
    {
        $checks = is_array($request->checks) ? $request->checks : [];
        $received = $request->received_date?->toDateString() ?? '';
        $due = $request->due_date?->toDateString() ?? '';
        $newDue = $request->new_due_date?->toDateString() ?? '';
        $responded = $request->responded_date?->toDateString() ?? '';
        $extension = (string) ($request->extension ?: 'None');
        $dueUsed = ($extension === 'Approved' && $newDue !== '') ? $newDue : $due;
        $dueMeta = self::duePill($dueUsed);

        $normalizedChecks = [];
        foreach (array_keys(self::requestChecks()) as $checkKey) {
            $normalizedChecks[$checkKey] = ! empty($checks[$checkKey]);
        }

        return [
            'id' => (int) $request->id,
            'stage_name' => (string) $request->stage_name,
            'status' => (string) ($request->status ?: 'Open'),
            'from' => (string) $request->from_party,
            'type' => (string) ($request->request_type ?: 'Further information'),
            'ref' => (string) ($request->request_ref ?? ''),
            'received' => $received,
            'due' => $due,
            'extension' => $extension,
            'new_due' => $newDue,
            'responded' => $responded,
            'due_used' => $dueUsed,
            'due_label' => $dueMeta['label'],
            'due_class' => $dueMeta['class'],
            'checks' => $normalizedChecks,
            'can_complete' => self::requestIsComplete($normalizedChecks, $received, $due, $responded, $extension, $newDue),
            'received_display' => $received !== '' ? Carbon::parse($received)->format('d/m/Y') : '',
            'responded_display' => $responded !== '' ? Carbon::parse($responded)->format('d/m/Y') : '',
        ];
    }

    /**
     * @param  array<string, bool>  $checks
     */
    public static function requestIsComplete(
        array $checks,
        string $received,
        string $due,
        string $responded,
        string $extension,
        string $newDue
    ): bool {
        foreach (array_keys(self::requestChecks()) as $checkKey) {
            if (empty($checks[$checkKey])) {
                return false;
            }
        }

        if ($received === '' || $due === '' || $responded === '') {
            return false;
        }

        return ! ($extension === 'Approved' && $newDue === '');
    }

    /**
     * @return array{label: string, class: string}
     */
    public static function duePill(?string $date): array
    {
        if (! $date || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return ['label' => '', 'class' => ''];
        }

        $days = Carbon::today()->diffInDays(Carbon::parse($date)->startOfDay(), false);
        $when = $days < 0
            ? abs($days).' day'.(abs($days) === 1 ? '' : 's').' overdue'
            : ($days === 0 ? 'today' : 'in '.$days.' day'.($days === 1 ? '' : 's'));
        $label = $days < 0 ? $when : 'Due '.$when;
        $class = $days <= 7 ? 'r' : ($days <= 14 ? 'a' : 'b');

        return ['label' => $label, 'class' => $class];
    }
}
