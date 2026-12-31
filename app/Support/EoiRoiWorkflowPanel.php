<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\ClientEoiReference;
use App\Models\ClientMatter;
use App\Models\EoiWorkflowHistory;
use App\Models\EoiWorkflowTask;
use App\Models\Staff;
use App\Models\Workflow;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class EoiRoiWorkflowPanel
{
    /**
     * @return array{
     *     followup_date: string,
     *     workflow_data: array<string, mixed>,
     *     eois: list<array<string, mixed>>,
     *     fields_by_stage: array<string, list<array<string, mixed>>>,
     *     tasks: list<array<string, mixed>>,
     *     history: list<array<string, mixed>>,
     *     officers: list<array{id: int, name: string}>,
     *     task_types: list<string>
     * }
     */
    public static function forMatter(?object $matter, object $client, $allStages): array
    {
        $empty = [
            'followup_date' => '',
            'workflow_data' => [],
            'eois' => [],
            'fields_by_stage' => [],
            'tasks' => [],
            'history' => [],
            'officers' => [],
            'task_types' => self::taskTypes(),
        ];

        if (! $matter || empty($matter->id) || empty($client->id)) {
            return $empty;
        }

        $clientModel = $client instanceof Admin
            ? $client
            : Admin::query()->find((int) $client->id);

        if (! $clientModel) {
            return $empty;
        }

        $workflowData = self::workflowData($matter);
        $eois = self::eoiRows($clientModel, $workflowData);
        $fieldsByStage = [];

        foreach ($allStages as $stage) {
            $stageName = (string) ($stage->name ?? '');
            $fieldsByStage[$stageName] = self::fieldsForStage($stageName, $clientModel, $eois, $workflowData);
        }

        return [
            'followup_date' => $clientModel->followup_date
                ? Carbon::parse($clientModel->followup_date)->toDateString()
                : '',
            'workflow_data' => $workflowData,
            'eois' => $eois,
            'fields_by_stage' => $fieldsByStage,
            'tasks' => self::tasksForMatter((int) $matter->id),
            'history' => self::historyForMatter((int) $matter->id),
            'officers' => self::officers(),
            'task_types' => self::taskTypes(),
        ];
    }

    /**
     * @return list<string>
     */
    public static function taskTypes(): array
    {
        return ['Task', 'Document chase', 'Immi request', 'State request'];
    }

    /**
     * @return array<string, mixed>
     */
    public static function workflowData(object $matter): array
    {
        $raw = $matter->eoi_workflow_data ?? null;
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        return is_array($raw) ? $raw : [];
    }

    public static function recordHistory(object $matter, string $body): void
    {
        if (! Schema::hasTable('eoi_workflow_histories') || trim($body) === '') {
            return;
        }

        if (! self::matterUsesEoiWorkflow($matter)) {
            return;
        }

        EoiWorkflowHistory::query()->create([
            'client_id' => (int) $matter->client_id,
            'client_matter_id' => (int) $matter->id,
            'body' => trim($body),
            'created_by' => Auth::guard('admin')->id(),
        ]);
    }

    public static function matterUsesEoiWorkflow(object $matter): bool
    {
        if (empty($matter->workflow_id)) {
            return false;
        }

        $name = Workflow::query()->where('id', $matter->workflow_id)->value('name');

        return EoiRoiWorkflowStages::isEoiRoiWorkflowName($name);
    }

    /**
     * @return list<string>
     */
    public static function missingRequiredFields(ClientMatter $matter, Admin $client, string $stageName): array
    {
        $workflowData = self::workflowData($matter);
        $missing = [];

        foreach (self::fieldsForStage($stageName, $client, self::eoiRows($client, $workflowData), $workflowData) as $field) {
            if (($field['kind'] ?? '') === 'notice') {
                $missing[] = (string) ($field['text'] ?? 'Required EOI details');

                continue;
            }
            if (trim((string) ($field['value'] ?? '')) === '') {
                $missing[] = (string) ($field['label'] ?? 'Required field');
            }
        }

        return $missing;
    }

    /**
     * @param  list<array<string, mixed>>  $eois
     * @param  array<string, mixed>  $workflowData
     * @return list<array<string, mixed>>
     */
    public static function fieldsForStage(string $stageName, Admin $client, array $eois, array $workflowData): array
    {
        $normalized = strtolower(trim($stageName));
        $fields = [];

        if ($normalized === 'checklist & initial email sent') {
            $fields[] = self::field('followup_date', 'Follow-up date', 'date', $client->followup_date
                ? Carbon::parse($client->followup_date)->toDateString()
                : '');
        }

        if ($normalized === 'eoi & roi preparation') {
            if ($eois === []) {
                $fields[] = self::notice('Add an EOI entry in the EOI / ROI tab.');
            }
            foreach ($eois as $index => $eoi) {
                $label = 'EOI '.($index + 1);
                if ($eoi['occupation'] === '') {
                    $fields[] = self::notice($label.': enter the occupation in the EOI / ROI tab');
                }
                if ($eoi['subclasses'] === '') {
                    $fields[] = self::notice($label.': enter the subclass in the EOI / ROI tab');
                }
                $stateLabel = $eoi['states'] !== '' ? ' ('.$eoi['states'].')' : '';
                $fields[] = self::field('eoi.'.$eoi['id'].'.roi_required', $label.$stateLabel.': ROI required?', 'select', (string) $eoi['roi_required'], (int) $eoi['id'], ['Required', 'Not required']);
            }
        }

        if ($normalized === 'senior agent verification') {
            foreach ($eois as $index => $eoi) {
                $fields[] = self::field('eoi.'.$eoi['id'].'.points', 'EOI '.($index + 1).': points to record', 'number', (string) $eoi['points'], (int) $eoi['id']);
            }
            $fields[] = self::field('verified_by', 'Verified by', 'select', (string) ($workflowData['verified_by'] ?? ''), null, self::officerNames());
        }

        if ($normalized === 'eoi submitted') {
            foreach ($eois as $index => $eoi) {
                $label = 'EOI '.($index + 1);
                $fields[] = self::field('eoi.'.$eoi['id'].'.number', $label.': EOI number', 'text', (string) $eoi['number'], (int) $eoi['id']);
                $fields[] = self::field('eoi.'.$eoi['id'].'.submitted', $label.': submission date', 'date', (string) $eoi['submitted'], (int) $eoi['id']);
            }
        }

        if ($normalized === 'roi submitted') {
            foreach ($eois as $index => $eoi) {
                if (($eoi['roi_required'] ?? '') === 'Not required') {
                    continue;
                }
                $label = $eoi['states'] !== '' ? $eoi['states'] : 'EOI '.($index + 1);
                $fields[] = self::field('eoi.'.$eoi['id'].'.roi_ref', $label.': ROI reference', 'text', (string) $eoi['roi_ref'], (int) $eoi['id']);
                $fields[] = self::field('eoi.'.$eoi['id'].'.roi_date', $label.': ROI date', 'date', (string) $eoi['roi_date'], (int) $eoi['id']);
            }
        }

        if ($normalized === 'update required') {
            $fields[] = self::field('update_trigger', 'Update trigger', 'select', (string) ($workflowData['update_trigger'] ?? ''), null, [
                'Document expiry',
                'Client request',
                'Department / state request',
            ]);
            $fields[] = self::field('verified_by', 'Verified by', 'select', (string) ($workflowData['verified_by'] ?? ''), null, self::officerNames());
        }

        if ($normalized === 'invitation received') {
            $options = [];
            foreach ($eois as $index => $eoi) {
                $options[(string) $eoi['id']] = ($eoi['number'] !== '' ? $eoi['number'] : 'EOI '.($index + 1)).' · '.$eoi['subclasses'].' '.$eoi['states'];
            }
            $inviteId = (string) ($workflowData['invite_eoi_id'] ?? '');
            $fields[] = self::field('invite_eoi_id', 'Which EOI was invited?', 'select', $inviteId, null, $options);
            $invited = collect($eois)->firstWhere('id', (int) $inviteId) ?: ($eois[0] ?? null);
            if ($invited) {
                $fields[] = self::field('eoi.'.$invited['id'].'.invite_type', 'Invitation type', 'select', (string) $invited['invite_type'], (int) $invited['id'], [
                    'Pre-invitation',
                    'Direct invitation',
                ]);
                $fields[] = self::field('eoi.'.$invited['id'].'.invited', 'Invitation date', 'date', (string) $invited['invited'], (int) $invited['id']);
                $fields[] = self::field('eoi.'.$invited['id'].'.deadline', 'Response deadline', 'date', (string) $invited['deadline'], (int) $invited['id']);
            }
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function saveFields(ClientMatter $matter, Admin $client, array $input): void
    {
        $workflowData = self::workflowData($matter);
        $eoiExtras = is_array($workflowData['eois'] ?? null) ? $workflowData['eois'] : [];

        if (array_key_exists('followup_date', $input)) {
            $client->followup_date = filled($input['followup_date'] ?? null) ? $input['followup_date'] : null;
            $client->save();
        }

        foreach (['verified_by', 'update_trigger', 'invite_eoi_id', 'next_review'] as $key) {
            if (array_key_exists($key, $input)) {
                $workflowData[$key] = $input[$key];
            }
        }

        $eoiInputs = is_array($input['eois'] ?? null) ? $input['eois'] : [];
        foreach ($eoiInputs as $eoiId => $values) {
            if (! is_array($values)) {
                continue;
            }

            $eoi = ClientEoiReference::query()
                ->where('id', (int) $eoiId)
                ->where('client_id', $client->id)
                ->first();
            if (! $eoi) {
                continue;
            }

            if (array_key_exists('occupation', $values)) {
                $eoi->EOI_occupation = $values['occupation'] ?: null;
            }
            if (array_key_exists('points', $values)) {
                $eoi->EOI_point = $values['points'] === '' ? null : $values['points'];
            }
            if (array_key_exists('number', $values)) {
                $eoi->EOI_number = $values['number'] ?: null;
            }
            if (array_key_exists('submitted', $values)) {
                $eoi->EOI_submission_date = $values['submitted'] ?: null;
            }
            if (array_key_exists('roi_ref', $values)) {
                $eoi->EOI_ROI = $values['roi_ref'] ?: null;
            }
            if (array_key_exists('invited', $values)) {
                $eoi->eoi_invitation_date = $values['invited'] ?: null;
            }
            if (ClientEoiReference::hasSharedWorkflowColumns()) {
                foreach (ClientEoiReference::SHARED_WORKFLOW_COLUMNS as $extraKey => $column) {
                    if (array_key_exists($extraKey, $values)) {
                        $eoi->{$column} = self::cleanSharedValue($extraKey, $values[$extraKey]);
                    }
                }
            }
            $eoi->save();

            $extra = is_array($eoiExtras[(string) $eoi->id] ?? null) ? $eoiExtras[(string) $eoi->id] : [];
            foreach (['roi_required', 'roi_date', 'invite_type', 'deadline'] as $extraKey) {
                if (array_key_exists($extraKey, $values)) {
                    $extra[$extraKey] = $values[$extraKey];
                }
            }
            $eoiExtras[(string) $eoi->id] = $extra;
        }

        $workflowData['eois'] = $eoiExtras;
        $matter->eoi_workflow_data = $workflowData;
        $matter->save();
    }

    private static function cleanSharedValue(string $key, mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            return null;
        }

        return match ($key) {
            'roi_required' => in_array($value, ClientEoiReference::ROI_OPTIONS, true) ? $value : null,
            'invite_type' => in_array($value, ClientEoiReference::INVITATION_TYPES, true) ? $value : null,
            default => rescue(fn () => Carbon::parse($value)->toDateString(), null, false),
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function eoiRows(Admin $client, array $workflowData): array
    {
        if (! Schema::hasTable('client_eoi_references')) {
            return [];
        }

        $extras = is_array($workflowData['eois'] ?? null) ? $workflowData['eois'] : [];
        $useSharedColumns = ClientEoiReference::hasSharedWorkflowColumns();

        return ClientEoiReference::query()
            ->where('client_id', $client->id)
            ->orderBy('id')
            ->get()
            ->map(function (ClientEoiReference $eoi) use ($extras, $useSharedColumns) {
                $extra = is_array($extras[(string) $eoi->id] ?? null) ? $extras[(string) $eoi->id] : [];
                if ($useSharedColumns) {
                    $extra = [
                        'roi_required' => $eoi->roi_required,
                        'roi_date' => $eoi->roi_submitted_date?->toDateString(),
                        'invite_type' => $eoi->invitation_type,
                        'deadline' => $eoi->response_deadline?->toDateString(),
                    ];
                }
                $subclasses = is_array($eoi->eoi_subclasses) && $eoi->eoi_subclasses !== []
                    ? $eoi->eoi_subclasses
                    : array_filter([(string) $eoi->EOI_subclass]);
                $states = is_array($eoi->eoi_states) && $eoi->eoi_states !== []
                    ? $eoi->eoi_states
                    : array_filter([(string) $eoi->EOI_state]);
                $roiRequired = (string) ($extra['roi_required'] ?? '');
                if ($roiRequired === '') {
                    $roiRequired = collect($subclasses)->contains(fn ($subclass) => in_array((string) $subclass, ['190', '491'], true))
                        ? 'Required'
                        : 'Not required';
                }

                return [
                    'id' => (int) $eoi->id,
                    'number' => (string) ($eoi->EOI_number ?? ''),
                    'occupation' => (string) ($eoi->EOI_occupation ?? ''),
                    'points' => $eoi->EOI_point !== null ? (string) $eoi->EOI_point : '',
                    'submitted' => $eoi->EOI_submission_date ? $eoi->EOI_submission_date->toDateString() : '',
                    'invited' => $eoi->eoi_invitation_date ? $eoi->eoi_invitation_date->toDateString() : '',
                    'roi_ref' => (string) ($eoi->EOI_ROI ?? ''),
                    'roi_required' => $roiRequired,
                    'roi_date' => (string) ($extra['roi_date'] ?? ''),
                    'invite_type' => (string) ($extra['invite_type'] ?? ''),
                    'deadline' => (string) ($extra['deadline'] ?? ''),
                    'subclasses' => implode(', ', $subclasses),
                    'states' => implode(', ', $states),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function tasksForMatter(int $matterId): array
    {
        if (! Schema::hasTable('eoi_workflow_tasks')) {
            return [];
        }

        return EoiWorkflowTask::query()
            ->with('officer')
            ->where('client_matter_id', $matterId)
            ->orderBy('is_done')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(function (EoiWorkflowTask $task) {
                $officer = $task->officer
                    ? trim(($task->officer->first_name ?? '').' '.($task->officer->last_name ?? ''))
                    : '';

                return [
                    'id' => (int) $task->id,
                    'title' => (string) $task->title,
                    'task_type' => (string) $task->task_type,
                    'due_date' => $task->due_date ? $task->due_date->format('d/m/Y') : '',
                    'officer' => $officer,
                    'is_done' => (bool) $task->is_done,
                ];
            })
            ->all();
    }

    /**
     * @return list<array{at: string, body: string}>
     */
    private static function historyForMatter(int $matterId): array
    {
        if (! Schema::hasTable('eoi_workflow_histories')) {
            return [];
        }

        return EoiWorkflowHistory::query()
            ->where('client_matter_id', $matterId)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (EoiWorkflowHistory $row) => [
                'at' => optional($row->created_at)?->format('d/m/Y, g:i a') ?? '',
                'body' => (string) $row->body,
            ])
            ->all();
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
    private static function field(string $key, string $label, string $type, string $value, ?int $eoiId = null, array $options = []): array
    {
        return [
            'kind' => 'field',
            'key' => $key,
            'label' => $label,
            'type' => $type,
            'value' => $value,
            'eoi_id' => $eoiId,
            'options' => $options,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function notice(string $text): array
    {
        return [
            'kind' => 'notice',
            'text' => $text,
        ];
    }
}
