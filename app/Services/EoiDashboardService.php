<?php

namespace App\Services;

use App\Models\ClientEoiReference;
use App\Models\Staff;
use App\Support\EoiRoiSheetPresenter;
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
    ) {}

    private const LIST_PER_PAGE = 10;

    /**
     * @return array{
     *     figures: list<array{key: string, label: string, count: int, hot: bool}>,
     *     actions: LengthAwarePaginator,
     *     stages: list<array{key: string, label: string, count: int}>,
     *     dates: LengthAwarePaginator,
     *     officers: list<array{name: string, count: int}>,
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

        $rows = $this->loadRows($staff);
        $closed = EoiRoiSheetPresenter::closedStatuses();
        $today = Carbon::today();

        $active = $rows->filter(function ($row) use ($closed) {
            $status = $row->eoi_status;

            return $status === null || $status === '' || ! in_array($status, $closed, true);
        })->values();

        $figures = [
            ['key' => 'active', 'label' => 'Active EOI files', 'count' => $active->count(), 'hot' => false],
            ['key' => 'monitor', 'label' => 'Awaiting invitation', 'count' => $active->where('eoi_status', ClientEoiReference::STATUS_SUBMITTED)->count(), 'hot' => false],
            ['key' => 'invited', 'label' => 'Invited', 'count' => $active->where('eoi_status', ClientEoiReference::STATUS_INVITED)->count(), 'hot' => false],
            ['key' => 'review', 'label' => 'Review or follow-up due', 'count' => $active->filter(fn ($row) => $this->followUpIsDue($row, $today))->count(), 'hot' => true],
            ['key' => 'points', 'label' => 'Points or verification issue', 'count' => $active->filter(fn ($row) => $this->hasPointsOrVerificationIssue($row))->count(), 'hot' => true],
        ];

        $actions = $active
            ->map(fn ($row) => $this->actionForRow($row, $today))
            ->filter()
            ->sortBy([
                ['priority_rank', 'desc'],
                ['sort_date', 'asc'],
            ])
            ->unique('client_id')
            ->values()
            ->all();

        $stageCounts = [];
        foreach (EoiRoiSheetPresenter::stages() as $key => $label) {
            $stageCounts[$key] = ['key' => $key, 'label' => $label, 'count' => 0];
        }
        foreach ($rows as $row) {
            $workflow = EoiRoiSheetPresenter::workflow($row);
            $key = $workflow['key'];
            if (! isset($stageCounts[$key])) {
                $stageCounts[$key] = ['key' => $key, 'label' => $workflow['label'], 'count' => 0];
            }
            $stageCounts[$key]['count']++;
        }

        $dates = $this->upcomingDates($active, $today);

        $officers = $active
            ->groupBy(fn ($row) => EoiRoiSheetPresenter::officerName(
                data_get($row, 'officer_agent_name'),
                data_get($row, 'officer_responsible_name')
            ))
            ->map(fn (Collection $group, string $name) => [
                'name' => $name,
                'count' => $group->count(),
            ])
            ->sortByDesc('count')
            ->values()
            ->all();

        return [
            'figures' => $figures,
            'actions' => $this->paginateList($actions, 'action_page', $request),
            'stages' => array_values($stageCounts),
            'dates' => $this->paginateList($dates, 'dates_page', $request),
            'officers' => $officers,
            'canOpenSheet' => $canOpenSheet,
        ];
    }

    /**
     * @return array{
     *     figures: list<array{key: string, label: string, count: int, hot: bool}>,
     *     actions: LengthAwarePaginator,
     *     stages: list<array{key: string, label: string, count: int}>,
     *     dates: LengthAwarePaginator,
     *     officers: list<array{name: string, count: int}>,
     *     canOpenSheet: bool
     * }
     */
    private function emptyDashboard(bool $canOpenSheet, Request $request): array
    {
        $figures = [];
        foreach (EoiRoiSheetPresenter::chips() as $key => $label) {
            if (in_array($key, ['action', 'closed'], true)) {
                continue;
            }
            $figures[] = [
                'key' => $key,
                'label' => $label === 'All active' ? 'Active EOI files' : $label,
                'count' => 0,
                'hot' => in_array($key, ['review', 'points'], true),
            ];
        }

        $stages = [];
        foreach (EoiRoiSheetPresenter::stages() as $key => $label) {
            $stages[] = ['key' => $key, 'label' => $label, 'count' => 0];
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

        if (Schema::hasColumn('client_eoi_references', 'EOI_point')) {
            $query->addSelect('eoi.EOI_point as individual_points');
        }
        if (Schema::hasColumn('client_eoi_references', 'EOI_number')) {
            $query->addSelect('eoi.EOI_number');
        }
        if (Schema::hasColumn('client_eoi_references', 'EOI_submission_date')) {
            $query->addSelect('eoi.EOI_submission_date');
        }
        if (Schema::hasColumn('client_eoi_references', 'eoi_invitation_date')) {
            $query->addSelect('eoi.eoi_invitation_date');
        }
        foreach (['staff_verified', 'confirmation_email_sent_at', 'client_confirmation_status'] as $column) {
            if (Schema::hasColumn('client_eoi_references', $column)) {
                $query->addSelect('eoi.'.$column);
            }
        }
        if (Schema::hasColumn('admins', 'followup_date')) {
            $query->addSelect('admins.followup_date as client_followup_date');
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
                DB::raw('NULL as deadline'),
                DB::raw('NULL as officer_agent_name'),
                DB::raw('NULL as officer_responsible_name'),
            ]);

            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        $hasMatterAgent = Schema::hasColumn('client_matters', 'sel_migration_agent');
        $hasMatterResponsible = Schema::hasColumn('client_matters', 'sel_person_responsible');
        $matterAgentSelect = $hasMatterAgent ? 'cm.sel_migration_agent' : 'NULL AS sel_migration_agent';
        $matterResponsibleSelect = $hasMatterResponsible ? 'cm.sel_person_responsible' : 'NULL AS sel_person_responsible';

        if ($driver === 'pgsql') {
            $latestEoiMatterSql = "
                SELECT DISTINCT ON (cm.client_id)
                    cm.client_id,
                    cm.client_unique_matter_no,
                    cm.id AS matter_id,
                    cm.deadline,
                    {$matterAgentSelect},
                    {$matterResponsibleSelect}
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
                    cm.deadline,
                    {$matterAgentSelect},
                    {$matterResponsibleSelect}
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
                'latest_eoi_matter.deadline',
            ])
            ->whereNotNull('latest_eoi_matter.matter_id');

        if (Schema::hasTable('staff')) {
            $query->leftJoin('staff as officer_agent', 'officer_agent.id', '=', 'latest_eoi_matter.sel_migration_agent')
                ->leftJoin('staff as officer_responsible', 'officer_responsible.id', '=', 'latest_eoi_matter.sel_person_responsible')
                ->addSelect([
                    DB::raw("TRIM(CONCAT(COALESCE(officer_agent.first_name, ''), ' ', COALESCE(officer_agent.last_name, ''))) as officer_agent_name"),
                    DB::raw("TRIM(CONCAT(COALESCE(officer_responsible.first_name, ''), ' ', COALESCE(officer_responsible.last_name, ''))) as officer_responsible_name"),
                ]);
        } else {
            $query->addSelect([
                DB::raw('NULL as officer_agent_name'),
                DB::raw('NULL as officer_responsible_name'),
            ]);
        }
    }

    private function followUpIsDue(object $row, Carbon $today): bool
    {
        $date = data_get($row, 'client_followup_date');
        if ($date === null || $date === '') {
            return false;
        }

        try {
            return Carbon::parse($date)->startOfDay()->lte($today);
        } catch (\Throwable) {
            return false;
        }
    }

    private function hasPointsOrVerificationIssue(object $row): bool
    {
        $points = data_get($row, 'individual_points');
        if ($points === null || $points === '') {
            return true;
        }

        if (Schema::hasColumn('client_eoi_references', 'staff_verified')) {
            return ! (bool) data_get($row, 'staff_verified');
        }

        return false;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function actionForRow(object $row, Carbon $today): ?array
    {
        $priority = null;
        $what = null;
        $sortDate = '9999-12-31';

        if (($row->eoi_status ?? null) === ClientEoiReference::STATUS_INVITED) {
            $priority = 'Urgent';
            $what = 'Invitation recorded — prepare the next step';
            $inviteDate = data_get($row, 'eoi_invitation_date');
            if ($inviteDate) {
                $sortDate = Carbon::parse($inviteDate)->toDateString();
            }
        } elseif ($this->followUpIsDue($row, $today)) {
            $priority = 'Soon';
            $what = 'Follow-up due';
            $sortDate = Carbon::parse($row->client_followup_date)->toDateString();
        } elseif ($this->hasPointsOrVerificationIssue($row)) {
            $priority = 'Soon';
            $what = ((data_get($row, 'individual_points') === null || data_get($row, 'individual_points') === '')
                ? 'Points missing'
                : 'Pending verification');
        }

        if ($what === null) {
            return null;
        }

        return [
            'client_id' => (int) $row->client_id,
            'client_name' => trim(($row->first_name ?? '').' '.($row->last_name ?? '')) ?: 'Unnamed client',
            'crm_client_ref' => (string) ($row->crm_client_ref ?? ''),
            'matter_id' => $row->matter_id ?? null,
            'what' => $what,
            'officer' => EoiRoiSheetPresenter::officerName(
                data_get($row, 'officer_agent_name'),
                data_get($row, 'officer_responsible_name')
            ),
            'priority' => $priority,
            'priority_rank' => $priority === 'Urgent' ? 3 : 2,
            'sort_date' => $sortDate,
        ];
    }

    /**
     * @param  Collection<int, object>  $active
     * @return list<array<string, mixed>>
     */
    private function upcomingDates(Collection $active, Carbon $today): array
    {
        $windowEnd = $today->copy()->addDays(120);
        $items = [];

        foreach ($active as $row) {
            $clientName = trim(($row->first_name ?? '').' '.($row->last_name ?? '')) ?: 'Unnamed client';
            $base = [
                'client_id' => (int) $row->client_id,
                'client_name' => $clientName,
                'matter_id' => $row->matter_id ?? null,
            ];

            foreach ([
                'eoi_invitation_date' => 'Invitation date',
                'client_followup_date' => 'Follow-up',
                'deadline' => 'Matter deadline',
            ] as $field => $label) {
                $raw = data_get($row, $field);
                if ($raw === null || $raw === '') {
                    continue;
                }
                try {
                    $date = Carbon::parse($raw)->startOfDay();
                } catch (\Throwable) {
                    continue;
                }
                if ($date->lt($today->copy()->subDays(14)) || $date->gt($windowEnd)) {
                    continue;
                }
                $items[] = $base + [
                    'date' => $date->toDateString(),
                    'date_display' => $date->format('d/m/Y'),
                    'what' => $label,
                ];
            }

            $submitted = data_get($row, 'EOI_submission_date');
            if (($row->eoi_status ?? null) === ClientEoiReference::STATUS_SUBMITTED && $submitted) {
                try {
                    $expiry = Carbon::parse($submitted)->startOfDay()->addYears(2);
                } catch (\Throwable) {
                    $expiry = null;
                }
                if ($expiry && $expiry->lte($windowEnd)) {
                    $items[] = $base + [
                        'date' => $expiry->toDateString(),
                        'date_display' => $expiry->format('d/m/Y'),
                        'what' => 'EOI expires (2 years)',
                    ];
                }
            }
        }

        usort($items, fn (array $a, array $b) => strcmp($a['date'], $b['date']));

        $unique = [];
        foreach ($items as $item) {
            $unique[$item['client_id'].'|'.$item['what'].'|'.$item['date']] = $item;
        }

        return array_values($unique);
    }
}
