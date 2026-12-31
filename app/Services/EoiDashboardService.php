<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\ClientEoiReference;
use App\Models\EoiWorkflowTask;
use App\Models\Staff;
use App\Support\EoiRoiWorkflowStages;
use App\Support\StaffClientVisibility;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EoiDashboardService
{
    public function __construct(
        protected ExpireSubmittedEoisService $expireSubmittedEois,
        protected EoiRoiTabAlertService $tabAlerts,
    ) {}

    private const LIST_PER_PAGE = 10;

    private const CLOSED_STAGE = 'File Closed';

    private const MONITOR_STAGE = 'Awaiting Invitation & Monitoring';

    /**
     * @return array{
     *     figures: list<array{key: string, label: string, count: int, hot: bool, sheet: array<string, string>}>,
     *     actions: LengthAwarePaginator,
     *     stages: list<array{key: string, label: string, count: int}>,
     *     dates: LengthAwarePaginator,
     *     officers: list<array{id: int|string, name: string, count: int}>,
     *     canOpenSheet: bool
     * }
     */
    public function build(Staff $staff, Request $request): array
    {
        $canOpenSheet = $staff->hasCrmModule('20') && $staff->allowsCrmSheet('eoi-roi');

        if (! Schema::hasTable('client_eoi_references') || ! Schema::hasTable('admins')) {
            return $this->emptyDashboard($canOpenSheet, $request);
        }

        try {
            $this->expireSubmittedEois->expire();
        } catch (\Throwable) {
            // Keep the dashboard readable if expiry cannot run.
        }

        $stageMap = $this->workflowStages();
        $files = $this->filesFromRows($this->loadRows($staff));
        $today = Carbon::today();
        $alertsByClient = $this->alertsForFiles($files, $today);

        $active = $files->filter(fn (object $file) => ! $this->isClosedFile($file, $stageMap))->values();

        $monitorStageId = $this->stageIdByName($stageMap, self::MONITOR_STAGE);
        $figures = [
            [
                'key' => 'active',
                'label' => 'Active EOI files',
                'count' => $active->count(),
                'hot' => false,
                'sheet' => ['chip' => 'active'],
            ],
            [
                'key' => 'monitor',
                'label' => 'Awaiting invitation',
                'count' => $active->filter(fn (object $file) => $this->fileIsOnStage($file, $monitorStageId, self::MONITOR_STAGE))->count(),
                'hot' => false,
                'sheet' => $monitorStageId
                    ? ['chip' => 'active', 'stage' => (string) $monitorStageId]
                    : ['chip' => 'monitor'],
            ],
            [
                'key' => 'invited',
                'label' => 'Invited',
                'count' => $active->filter(fn (object $file) => (bool) $file->has_invited)->count(),
                'hot' => false,
                'sheet' => ['chip' => 'invited'],
            ],
            [
                'key' => 'review',
                'label' => 'Review or follow-up due',
                'count' => $active->filter(fn (object $file) => $this->hasAlertKey($alertsByClient, (int) $file->client_id, ['review', 'follow']))->count(),
                'hot' => true,
                'sheet' => ['chip' => 'review'],
            ],
            [
                'key' => 'points',
                'label' => 'Points or verification issue',
                'count' => $active->filter(fn (object $file) => $this->hasAlertKey($alertsByClient, (int) $file->client_id, ['points', 'verify']))->count(),
                'hot' => true,
                'sheet' => ['chip' => 'points'],
            ],
        ];

        $actions = $active
            ->map(fn (object $file) => $this->actionForFile($file, $alertsByClient[(int) $file->client_id] ?? []))
            ->filter()
            ->sortBy([
                ['priority_rank', 'desc'],
                ['sort_date', 'asc'],
            ])
            ->values()
            ->all();

        $stageCounts = [];
        foreach ($stageMap as $stageId => $label) {
            $stageCounts[] = [
                'key' => (string) $stageId,
                'label' => $label,
                'count' => 0,
            ];
        }
        $stageIndex = [];
        foreach ($stageCounts as $index => $stage) {
            $stageIndex[$stage['key']] = $index;
            $stageIndex[$this->normalize($stage['label'])] = $index;
        }
        foreach ($files as $file) {
            $closed = $this->isClosedFile($file, $stageMap);
            $lookup = $closed
                ? (string) ($this->stageIdByName($stageMap, self::CLOSED_STAGE) ?? $this->normalize(self::CLOSED_STAGE))
                : (string) ($file->workflow_stage_id ?: $this->normalize((string) $file->stage_name));
            if (! isset($stageIndex[$lookup])) {
                continue;
            }
            $stageCounts[$stageIndex[$lookup]]['count']++;
        }

        $dates = $this->upcomingDates($active, $alertsByClient);

        return [
            'figures' => $figures,
            'actions' => $this->paginateList($actions, 'action_page', $request),
            'stages' => $stageCounts,
            'dates' => $this->paginateList($dates, 'dates_page', $request),
            'officers' => $this->workloadByPersonResponsible($active),
            'canOpenSheet' => $canOpenSheet,
        ];
    }

    /**
     * @return array{
     *     figures: list<array{key: string, label: string, count: int, hot: bool, sheet: array<string, string>}>,
     *     actions: LengthAwarePaginator,
     *     stages: list<array{key: string, label: string, count: int}>,
     *     dates: LengthAwarePaginator,
     *     officers: list<array{id: int|string, name: string, count: int}>,
     *     canOpenSheet: bool
     * }
     */
    private function emptyDashboard(bool $canOpenSheet, Request $request): array
    {
        $figures = [
            ['key' => 'active', 'label' => 'Active EOI files', 'count' => 0, 'hot' => false, 'sheet' => ['chip' => 'active']],
            ['key' => 'monitor', 'label' => 'Awaiting invitation', 'count' => 0, 'hot' => false, 'sheet' => ['chip' => 'monitor']],
            ['key' => 'invited', 'label' => 'Invited', 'count' => 0, 'hot' => false, 'sheet' => ['chip' => 'invited']],
            ['key' => 'review', 'label' => 'Review or follow-up due', 'count' => 0, 'hot' => true, 'sheet' => ['chip' => 'review']],
            ['key' => 'points', 'label' => 'Points or verification issue', 'count' => 0, 'hot' => true, 'sheet' => ['chip' => 'points']],
        ];

        $stages = [];
        foreach ($this->workflowStages() as $key => $label) {
            $stages[] = ['key' => (string) $key, 'label' => $label, 'count' => 0];
        }

        return [
            'figures' => $figures,
            'actions' => $this->paginateList([], 'action_page', $request),
            'stages' => $stages,
            'dates' => $this->paginateList([], 'dates_page', $request),
            'officers' => [],
            'canOpenSheet' => $canOpenSheet,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function paginateList(array $items, string $pageName, Request $request): LengthAwarePaginator
    {
        $page = max(1, (int) $request->input($pageName, 1));
        $total = count($items);
        $lastPage = max(1, (int) ceil($total / self::LIST_PER_PAGE));
        if ($page > $lastPage) {
            $page = $lastPage;
        }

        return new LengthAwarePaginator(
            array_slice($items, ($page - 1) * self::LIST_PER_PAGE, self::LIST_PER_PAGE),
            $total,
            self::LIST_PER_PAGE,
            $page,
            [
                'path' => $request->url(),
                'pageName' => $pageName,
                'query' => $request->query(),
            ]
        );
    }

    /**
     * @return Collection<int, object>
     */
    private function loadRows(Staff $staff): Collection
    {
        $query = DB::table('client_eoi_references as eoi')
            ->join('admins', 'eoi.client_id', '=', 'admins.id')
            ->select([
                'eoi.id as eoi_id',
                'eoi.eoi_status',
                'eoi.client_id',
                'admins.first_name',
                'admins.last_name',
                'admins.client_id as crm_client_ref',
            ]);

        if (Schema::hasColumn('client_eoi_references', 'EOI_submission_date')) {
            $query->addSelect('eoi.EOI_submission_date');
        }
        if (Schema::hasColumn('admins', 'is_archived')) {
            $query->where('admins.is_archived', 0);
        }
        if (Schema::hasColumn('admins', 'type')) {
            $query->whereIn('admins.type', ['client', 'lead']);
        }
        if (Schema::hasColumn('admins', 'is_deleted')) {
            $query->whereNull('admins.is_deleted');
        }

        $this->joinLatestEoiMatter($query);
        StaffClientVisibility::applyExcludeSuperAdminOnlyLockedClientsOnAdminJoin($query, 'admins', $staff);

        return $query->get()->map(function ($row) {
            $row->eoi_status = $this->expireSubmittedEois->effectiveStatus(
                data_get($row, 'eoi_status'),
                data_get($row, 'EOI_submission_date')
            );

            return $row;
        });
    }

    private function joinLatestEoiMatter(Builder $query): void
    {
        if (! Schema::hasTable('client_matters') || ! Schema::hasTable('matters')) {
            $query->addSelect([
                DB::raw('NULL as matter_id'),
                DB::raw('NULL as matter_internal_id'),
                DB::raw('NULL as workflow_stage_id'),
                DB::raw('NULL as stage_name'),
                DB::raw('NULL as officer_responsible_id'),
                DB::raw('NULL as officer_responsible_name'),
                DB::raw('NULL as officer_responsible_role'),
                DB::raw('NULL as eoi_workflow_data'),
            ]);

            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        $hasMatterResponsible = Schema::hasColumn('client_matters', 'sel_person_responsible');
        $hasMatterStage = Schema::hasColumn('client_matters', 'workflow_stage_id');
        $hasWorkflowData = Schema::hasColumn('client_matters', 'eoi_workflow_data');
        $matterResponsibleSelect = $hasMatterResponsible ? 'cm.sel_person_responsible' : 'NULL AS sel_person_responsible';
        $matterStageSelect = $hasMatterStage ? 'cm.workflow_stage_id' : 'NULL AS workflow_stage_id';
        $matterWorkflowDataSelect = $hasWorkflowData ? 'cm.eoi_workflow_data' : 'NULL AS eoi_workflow_data';

        if ($driver === 'pgsql') {
            $latestEoiMatterSql = "
                SELECT DISTINCT ON (cm.client_id)
                    cm.client_id,
                    cm.client_unique_matter_no,
                    cm.id AS matter_id,
                    {$matterResponsibleSelect},
                    {$matterStageSelect},
                    {$matterWorkflowDataSelect}
                FROM client_matters cm
                INNER JOIN matters m ON m.id = cm.sel_matter_id
                WHERE cm.matter_status = 1
                  AND (
                      LOWER(COALESCE(m.nick_name, '')) = 'eoi'
                      OR LOWER(COALESCE(m.title, '')) LIKE '%eoi%'
                      OR LOWER(COALESCE(m.title, '')) LIKE '%expression of interest%'
                      OR LOWER(COALESCE(m.title, '')) LIKE '%expression%'
                  )
                ORDER BY cm.client_id, cm.id DESC
            ";
        } else {
            $latestEoiMatterSql = "
                SELECT
                    cm.client_id,
                    cm.client_unique_matter_no,
                    cm.id AS matter_id,
                    {$matterResponsibleSelect},
                    {$matterStageSelect},
                    {$matterWorkflowDataSelect}
                FROM client_matters cm
                INNER JOIN matters m ON m.id = cm.sel_matter_id
                INNER JOIN (
                    SELECT cm2.client_id, MAX(cm2.id) AS latest_id
                    FROM client_matters cm2
                    INNER JOIN matters m2 ON m2.id = cm2.sel_matter_id
                    WHERE cm2.matter_status = 1
                      AND (
                          LOWER(COALESCE(m2.nick_name, '')) = 'eoi'
                          OR LOWER(COALESCE(m2.title, '')) LIKE '%eoi%'
                          OR LOWER(COALESCE(m2.title, '')) LIKE '%expression of interest%'
                          OR LOWER(COALESCE(m2.title, '')) LIKE '%expression%'
                      )
                    GROUP BY cm2.client_id
                ) latest ON latest.latest_id = cm.id
            ";
        }

        $query->join(DB::raw('('.$latestEoiMatterSql.') AS latest_eoi_matter'), 'latest_eoi_matter.client_id', '=', 'admins.id')
            ->addSelect([
                'latest_eoi_matter.client_unique_matter_no as matter_id',
                'latest_eoi_matter.matter_id as matter_internal_id',
                'latest_eoi_matter.workflow_stage_id',
                'latest_eoi_matter.sel_person_responsible as officer_responsible_id',
                'latest_eoi_matter.eoi_workflow_data',
            ])
            ->whereNotNull('latest_eoi_matter.matter_id');

        $stageIds = array_keys(EoiRoiWorkflowStages::sheetFilterStages());
        if ($stageIds !== [] && $hasMatterStage) {
            $query->whereIn('latest_eoi_matter.workflow_stage_id', $stageIds);
        }

        if (Schema::hasTable('workflow_stages') && $hasMatterStage) {
            $query->leftJoin('workflow_stages as eoi_stage', 'eoi_stage.id', '=', 'latest_eoi_matter.workflow_stage_id')
                ->addSelect('eoi_stage.name as stage_name');
        } else {
            $query->addSelect(DB::raw('NULL as stage_name'));
        }

        if (Schema::hasTable('staff')) {
            $query->leftJoin('staff as officer_responsible', 'officer_responsible.id', '=', 'latest_eoi_matter.sel_person_responsible')
                ->addSelect([
                    DB::raw("TRIM(CONCAT(COALESCE(officer_responsible.first_name, ''), ' ', COALESCE(officer_responsible.last_name, ''))) as officer_responsible_name"),
                    'officer_responsible.role as officer_responsible_role',
                ]);
        } else {
            $query->addSelect([
                DB::raw('NULL as officer_responsible_name'),
                DB::raw('NULL as officer_responsible_role'),
            ]);
        }
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return Collection<int, object>
     */
    private function filesFromRows(Collection $rows): Collection
    {
        return $rows
            ->groupBy(fn ($row) => (int) $row->client_id)
            ->map(function (Collection $group) {
                $file = $group->first();
                $file->has_invited = $group->contains(
                    fn ($row) => ($row->eoi_status ?? null) === ClientEoiReference::STATUS_INVITED
                );
                $file->person_responsible = $this->personResponsibleName(
                    data_get($file, 'officer_responsible_name')
                );

                return $file;
            })
            ->values();
    }

    /**
     * @param  Collection<int, object>  $files
     * @return array<int, list<array{severity: int, key: string, text: string, tab: string, date: string}>>
     */
    private function alertsForFiles(Collection $files, Carbon $today): array
    {
        $clientIds = $files->pluck('client_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        if ($clientIds === []) {
            return [];
        }

        $clients = Admin::query()
            ->whereIn('id', $clientIds)
            ->with(['eoiReferences', 'qualifications', 'experiences', 'testScores', 'occupations', 'partner', 'clientMatters'])
            ->get()
            ->keyBy('id');

        $tasksByMatter = $this->openTasksByMatter(
            $files->pluck('matter_internal_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all()
        );

        $alertsByClient = [];
        foreach ($files as $file) {
            $clientId = (int) $file->client_id;
            $client = $clients->get($clientId);
            $alerts = [];
            if ($client instanceof Admin) {
                try {
                    $alerts = $this->tabAlerts->forClient($client);
                } catch (\Throwable) {
                    $alerts = [];
                }
            }

            $alerts = array_merge($alerts, $this->reviewAlerts($file, $today), $this->taskAlerts($file, $tasksByMatter, $today));
            usort($alerts, function (array $left, array $right) {
                return [$right['severity'], $left['date'] ?: '9999-12-31']
                    <=> [$left['severity'], $right['date'] ?: '9999-12-31'];
            });
            $alertsByClient[$clientId] = $alerts;
        }

        return $alertsByClient;
    }

    /**
     * @param  list<int>  $matterIds
     * @return array<int, list<EoiWorkflowTask>>
     */
    private function openTasksByMatter(array $matterIds): array
    {
        if ($matterIds === [] || ! Schema::hasTable('eoi_workflow_tasks')) {
            return [];
        }

        return EoiWorkflowTask::query()
            ->whereIn('client_matter_id', $matterIds)
            ->where('is_done', false)
            ->whereNotNull('due_date')
            ->get()
            ->groupBy(fn (EoiWorkflowTask $task) => (int) $task->client_matter_id)
            ->map(fn (Collection $tasks) => $tasks->all())
            ->all();
    }

    /**
     * @return list<array{severity: int, key: string, text: string, tab: string, date: string}>
     */
    private function reviewAlerts(object $file, Carbon $today): array
    {
        if (! $this->fileIsOnStage($file, null, self::MONITOR_STAGE)) {
            return [];
        }

        $workflowData = $this->workflowData($file);
        $nextReview = $workflowData['next_review'] ?? null;
        if (! is_string($nextReview) || $nextReview === '') {
            return [];
        }

        try {
            $reviewDate = Carbon::parse($nextReview)->startOfDay();
        } catch (\Throwable) {
            return [];
        }

        $days = (int) $today->diffInDays($reviewDate, false);
        if ($days > 7) {
            return [];
        }

        $when = $days < 0
            ? abs($days).' day'.(abs($days) === 1 ? '' : 's').' overdue'
            : ($days === 0 ? 'today' : 'in '.$days.' day'.($days === 1 ? '' : 's'));

        return [[
            'severity' => $days <= 0 ? 3 : 2,
            'key' => 'review',
            'text' => '3-month review '.($days < 0 ? $when : 'due '.$when),
            'tab' => 'workflow',
            'date' => $reviewDate->toDateString(),
        ]];
    }

    /**
     * @param  array<int, list<EoiWorkflowTask>>  $tasksByMatter
     * @return list<array{severity: int, key: string, text: string, tab: string, date: string}>
     */
    private function taskAlerts(object $file, array $tasksByMatter, Carbon $today): array
    {
        $matterId = (int) ($file->matter_internal_id ?? 0);
        $alerts = [];
        foreach ($tasksByMatter[$matterId] ?? [] as $task) {
            if (! $task->due_date) {
                continue;
            }
            $days = (int) $today->diffInDays($task->due_date->copy()->startOfDay(), false);
            if ($days > 7) {
                continue;
            }
            $when = $days < 0
                ? abs($days).' day'.(abs($days) === 1 ? '' : 's').' overdue'
                : ($days === 0 ? 'due today' : 'due in '.$days.' day'.($days === 1 ? '' : 's'));
            $alerts[] = [
                'severity' => $days <= 0 ? 3 : 2,
                'key' => 'task',
                'text' => trim(($task->task_type ? $task->task_type.': ' : '').$task->title).', '.$when,
                'tab' => 'workflow',
                'date' => $task->due_date->toDateString(),
            ];
        }

        return $alerts;
    }

    /**
     * @param  list<array{severity: int, key: string, text: string, tab: string, date: string}>  $alerts
     * @return array<string, mixed>|null
     */
    private function actionForFile(object $file, array $alerts): ?array
    {
        $due = array_values(array_filter($alerts, fn (array $alert) => ($alert['severity'] ?? 0) >= 2));
        if ($due === []) {
            return null;
        }

        $first = $due[0];
        $priority = $this->priorityLabel((int) $first['severity']);

        return [
            'client_id' => (int) $file->client_id,
            'client_name' => trim(($file->first_name ?? '').' '.($file->last_name ?? '')) ?: 'Unnamed client',
            'crm_client_ref' => (string) ($file->crm_client_ref ?? ''),
            'matter_id' => $file->matter_id ?? null,
            'tab' => $this->clientTab($first['tab'] ?? 'eoiroi'),
            'what' => (string) $first['text'],
            'more' => max(0, count($due) - 1),
            'person_responsible' => (string) $file->person_responsible,
            'priority' => $priority,
            'priority_rank' => (int) $first['severity'],
            'sort_date' => $first['date'] !== '' ? $first['date'] : '9999-12-31',
        ];
    }

    /**
     * @param  Collection<int, object>  $active
     * @param  array<int, list<array{severity: int, key: string, text: string, tab: string, date: string}>>  $alertsByClient
     * @return list<array<string, mixed>>
     */
    private function upcomingDates(Collection $active, array $alertsByClient): array
    {
        $items = [];
        foreach ($active as $file) {
            foreach ($alertsByClient[(int) $file->client_id] ?? [] as $alert) {
                if (! in_array($alert['key'], ['expiry', 'age', 'invite', 'deadline'], true)) {
                    continue;
                }
                if (($alert['date'] ?? '') === '') {
                    continue;
                }
                try {
                    $date = Carbon::parse($alert['date'])->startOfDay();
                } catch (\Throwable) {
                    continue;
                }
                $items[] = [
                    'client_id' => (int) $file->client_id,
                    'client_name' => trim(($file->first_name ?? '').' '.($file->last_name ?? '')) ?: 'Unnamed client',
                    'matter_id' => $file->matter_id ?? null,
                    'tab' => $this->clientTab($alert['tab'] ?? 'eoiroi'),
                    'date' => $date->toDateString(),
                    'date_display' => $date->format('d/m/Y'),
                    'what' => (string) $alert['text'],
                ];
            }
        }

        usort($items, fn (array $a, array $b) => strcmp($a['date'], $b['date']));

        $unique = [];
        foreach ($items as $item) {
            $unique[$item['client_id'].'|'.$item['what'].'|'.$item['date']] = $item;
        }

        return array_values($unique);
    }

    /**
     * @param  Collection<int, object>  $active
     * @return list<array{id: int|string, name: string, count: int}>
     */
    private function workloadByPersonResponsible(Collection $active): array
    {
        if (! Schema::hasTable('staff')) {
            return [];
        }

        $personResponsibleIds = Staff::assignmentDropdownPersonResponsibleQuery()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $counts = [];
        $unassigned = 0;
        foreach ($active as $file) {
            $responsibleId = (int) ($file->officer_responsible_id ?? 0);
            if ($responsibleId > 0 && in_array($responsibleId, $personResponsibleIds, true)) {
                $counts[$responsibleId] = ($counts[$responsibleId] ?? 0) + 1;
            } else {
                $unassigned++;
            }
        }

        $rows = Staff::assignmentDropdownPersonResponsibleQuery()
            ->get(['id', 'first_name', 'last_name'])
            ->map(function (Staff $staff) use ($counts) {
                $name = trim(($staff->first_name ?? '').' '.($staff->last_name ?? ''));

                return [
                    'id' => (int) $staff->id,
                    'name' => $name !== '' ? $name : 'Person responsible',
                    'count' => (int) ($counts[(int) $staff->id] ?? 0),
                ];
            })
            ->sortBy([
                ['count', 'desc'],
                ['name', 'asc'],
            ])
            ->values()
            ->all();

        if ($unassigned > 0) {
            $rows[] = [
                'id' => 'unassigned',
                'name' => 'Unassigned',
                'count' => $unassigned,
            ];
        }

        return $rows;
    }

    /**
     * @return array<int|string, string>
     */
    private function workflowStages(): array
    {
        $stages = EoiRoiWorkflowStages::sheetFilterStages();
        if ($stages !== []) {
            return $stages;
        }

        $fallback = [];
        foreach (EoiRoiWorkflowStages::htmlStageNames() as $index => $name) {
            $fallback['html-'.$index] = $name;
        }

        return $fallback;
    }

    /**
     * @param  array<int|string, string>  $stageMap
     */
    private function isClosedFile(object $file, array $stageMap): bool
    {
        $closedId = $this->stageIdByName($stageMap, self::CLOSED_STAGE);

        if ($closedId && (int) ($file->workflow_stage_id ?? 0) === $closedId) {
            return true;
        }

        return $this->normalize((string) ($file->stage_name ?? '')) === $this->normalize(self::CLOSED_STAGE);
    }

    /**
     * @param  array<int|string, string>  $stageMap
     */
    private function stageIdByName(array $stageMap, string $name): ?int
    {
        foreach ($stageMap as $id => $label) {
            if ($this->normalize($label) === $this->normalize($name) && ctype_digit((string) $id)) {
                return (int) $id;
            }
        }

        return null;
    }

    private function fileIsOnStage(object $file, ?int $stageId, string $stageName): bool
    {
        if ($stageId && (int) ($file->workflow_stage_id ?? 0) === $stageId) {
            return true;
        }

        return $this->normalize((string) ($file->stage_name ?? '')) === $this->normalize($stageName);
    }

    /**
     * @param  array<int, list<array{severity: int, key: string, text: string, tab: string, date: string}>>  $alertsByClient
     * @param  list<string>  $keys
     */
    private function hasAlertKey(array $alertsByClient, int $clientId, array $keys): bool
    {
        foreach ($alertsByClient[$clientId] ?? [] as $alert) {
            if (in_array($alert['key'] ?? '', $keys, true)) {
                return true;
            }
        }

        return false;
    }

    private function personResponsibleName(mixed $name): string
    {
        $name = trim((string) $name);

        return $name !== '' ? $name : 'Unassigned';
    }

    private function priorityLabel(int $severity): string
    {
        return match ($severity) {
            3 => 'Urgent',
            2 => 'Soon',
            default => 'Check',
        };
    }

    private function clientTab(string $tab): string
    {
        return match ($tab) {
            'workflow' => 'workflow',
            'personaldetails' => 'personaldetails',
            default => 'eoiroi',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function workflowData(object $file): array
    {
        $raw = $file->eoi_workflow_data ?? null;
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    private function normalize(?string $value): string
    {
        return strtolower(trim((string) $value));
    }
}
