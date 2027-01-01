<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Controller;
use App\Mail\EoiConfirmationMail;
use App\Models\ActivitiesLog;
use App\Models\Admin;
use App\Models\ClientEoiReference;
use App\Models\Document;
use App\Models\EoiWorkflowTask;
use App\Models\Staff;
use App\Models\VisaDocumentType;
use App\Services\EmailConfigService;
use App\Services\EoiClientConfirmationNotificationService;
use App\Services\EoiRoiSheetFieldService;
use App\Services\EoiRoiTabAlertService;
use App\Services\EoiVerificationFingerprintService;
use App\Services\ExpireSubmittedEoisService;
use App\Services\PointsService;
use App\Services\SystemEmailLogService;
use App\Support\BranchOffice;
use App\Support\EoiConfirmationSubject;
use App\Support\EoiRoiSheetPresenter;
use App\Support\EoiRoiWorkflowStages;
use App\Support\StaffClientVisibility;
use App\Traits\ClientAuthorization;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class EoiRoiSheetController extends Controller
{
    use ClientAuthorization;

    protected PointsService $pointsService;

    protected EmailConfigService $emailConfigService;

    public function __construct(
        PointsService $pointsService,
        EmailConfigService $emailConfigService,
        protected ExpireSubmittedEoisService $expireSubmittedEois,
        protected EoiRoiSheetFieldService $sheetFields,
        protected EoiVerificationFingerprintService $fingerprint,
        protected EoiRoiTabAlertService $tabAlerts,
    ) {
        $this->pointsService = $pointsService;
        $this->emailConfigService = $emailConfigService;
        $this->middleware('auth:admin')->except([
            'showConfirmationPage',
            'showAmendmentPage',
            'processClientConfirmation',
            'showSuccessPage',
        ]);
    }

    /**
     * Display the EOI/ROI Sheet - List view
     *
     * @return View
     */
    public function index(Request $request)
    {
        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet('eoi-roi')) {
            abort(403, 'Unauthorized');
        }

        $perPage = (int) $request->get('per_page', 10);
        $allowedPerPage = [10, 20, 25, 50, 100, 200];
        if (! in_array($perPage, $allowedPerPage, true)) {
            $perPage = 10;
        }

        // Keep sheet status current even before the daily scheduler runs.
        $this->expireSubmittedEois->expire();

        // Build base query
        $query = $this->buildBaseQuery($request);

        // Apply filters
        $query = $this->applyFilters($query, $request);

        $chip = $this->resolvedSheetChip($request);
        $alertChip = in_array($chip, ['action', 'review', 'points'], true);

        if ($alertChip) {
            $query = $this->applySorting($query, $request);
            $filtered = $this->filterRowsByAlertChip($query->get(), $chip);
            $clientFileCount = $filtered->pluck('client_id')->unique()->count();
            $page = max(1, (int) $request->get('page', 1));
            $rows = new LengthAwarePaginator(
                $filtered->forPage($page, $perPage)->values(),
                $filtered->count(),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->except('page')]
            );
        } else {
            $clientFileCount = (int) (clone $query)->distinct()->count('admins.id');
            $query = $this->applySorting($query, $request);
            $rows = $query->paginate($perPage)->appends($request->except('page'));
        }

        $eoiRecords = ClientEoiReference::query()
            ->with(['verifier:id,first_name,last_name'])
            ->whereIn('id', $rows->getCollection()->pluck('eoi_id')->filter()->all())
            ->get()
            ->keyBy('id');

        $alertsByClient = $this->sheetAlertsForRows($rows->getCollection());
        $pointsMismatchCache = [];
        $rows->getCollection()->transform(function ($row) use ($eoiRecords, $alertsByClient, &$pointsMismatchCache) {
            $subclass = $this->getFirstSubclassFromRow($row);
            $row->partner_points = $this->calculatePartnerPoints($row->client_id, $subclass);
            $row->eoi_status = $this->expireSubmittedEois->effectiveStatus(
                data_get($row, 'eoi_status'),
                data_get($row, 'EOI_submission_date')
            );

            $clientId = (int) $row->client_id;
            $row->not_eligible = EoiRoiSheetPresenter::isNotEligible(data_get($row, 'eoi_workflow_data'));
            $alerts = $alertsByClient[$clientId] ?? [];
            if ($row->not_eligible) {
                $alerts = array_values(array_filter(
                    $alerts,
                    fn (array $alert) => in_array($alert['key'] ?? '', ['follow', 'task'], true)
                ));
            }
            $row->alerts = $alerts;
            $row->warnings_text = collect($alerts)->pluck('text')->filter()->implode(' | ');
            $row->eoi_record = $eoiRecords->get($row->eoi_id);
            $row->alert = EoiRoiSheetPresenter::alertFromList($alerts);
            $row->workflow = [
                'key' => (string) (data_get($row, 'workflow_stage_id') ?? ''),
                'label' => EoiRoiSheetPresenter::workflowStageLabel(data_get($row, 'stage_name')),
                'pill' => '',
            ];
            $mismatchKey = $clientId.'_'.(string) ($row->eoi_id ?? '');
            if (! array_key_exists($mismatchKey, $pointsMismatchCache)) {
                $pointsMismatchCache[$mismatchKey] = $this->calculatedPointsMismatch($row, $row->eoi_record);
            }
            $row->calculated_points = $pointsMismatchCache[$mismatchKey];
            $row->officer_name = EoiRoiSheetPresenter::officerName(
                data_get($row, 'officer_agent_name'),
                data_get($row, 'officer_responsible_name')
            );
            $row->follow_up_display = EoiRoiSheetPresenter::followUpDate(
                data_get($row, 'follow_up_action_date'),
                data_get($row, 'client_followup_date')
            );
            $row->next_action_display = EoiRoiSheetPresenter::nextActionValue(
                data_get($row, 'next_action_title'),
                data_get($row, 'next_action_description')
            );
            $row->officer_id = data_get($row, 'officer_agent_id') ?: data_get($row, 'officer_responsible_id');
            $row->follow_up_input = EoiRoiSheetPresenter::followUpInputDate(
                data_get($row, 'follow_up_action_date'),
                data_get($row, 'client_followup_date')
            );

            return $row;
        });

        // Count active filters
        $activeFilterCount = $this->countActiveFilters($request);
        $officers = Schema::hasTable('staff')
            ? Staff::query()->assignableForMatterDropdowns()->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name'])
            : collect();
        $handlingOffices = BranchOffice::workingOffices();
        $migrationAgents = $this->assigneeFilterStaff('sel_migration_agent', $officers);
        $personResponsibleStaff = $this->assigneeFilterStaff('sel_person_responsible', $officers);
        $personAssistingStaff = $this->assigneeFilterStaff('sel_person_assisting', $officers);
        $stages = EoiRoiWorkflowStages::sheetFilterStages();
        $chips = EoiRoiSheetPresenter::chips();
        $activeChip = $request->input('chip', 'active');
        if (! array_key_exists($activeChip, $chips)) {
            $activeChip = 'active';
        }
        $sortBy = $this->resolvedSheetSort($request);
        $sheetToggleableColumns = EoiRoiSheetPresenter::toggleableTableColumns();
        $sheetVisibleColumns = session()->has('eoi_roi_sheet_column_preferences')
            ? EoiRoiSheetPresenter::normalizeVisibleTableColumns(
                (array) session('eoi_roi_sheet_column_preferences', [])
            )
            : array_keys($sheetToggleableColumns);

        return view('crm.clients.sheets.eoi-roi', compact(
            'rows',
            'perPage',
            'activeFilterCount',
            'officers',
            'handlingOffices',
            'migrationAgents',
            'personResponsibleStaff',
            'personAssistingStaff',
            'stages',
            'chips',
            'activeChip',
            'sortBy',
            'clientFileCount',
            'sheetToggleableColumns',
            'sheetVisibleColumns'
        ));
    }

    /**
     * Remember which EOI/ROI sheet columns the user wants to see.
     */
    public function saveSheetColumns(Request $request): JsonResponse
    {
        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet('eoi-roi')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $allowed = implode(',', array_keys(EoiRoiSheetPresenter::toggleableTableColumns()));
        $validated = $request->validate([
            'visible_columns' => ['nullable', 'array'],
            'visible_columns.*' => ['string', 'in:'.$allowed],
        ]);

        $visibleColumns = EoiRoiSheetPresenter::normalizeVisibleTableColumns(
            $validated['visible_columns'] ?? []
        );
        session(['eoi_roi_sheet_column_preferences' => $visibleColumns]);

        return response()->json([
            'success' => true,
            'visible_columns' => $visibleColumns,
        ]);
    }

    /**
     * Display the EOI/ROI Sheet - Insights view
     *
     * @return View
     */
    public function insights(Request $request)
    {
        $this->expireSubmittedEois->expire();

        // Restrict to admin and super admin only (roles 1, 12)
        if (! in_array(\Auth::user()->role ?? 0, [1, 12])) {
            return redirect()->back()->with('error', 'Only admin and super admin can view insights.');
        }

        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet('eoi-roi')) {
            abort(403, 'Unauthorized');
        }

        // Build base query (without pagination)
        $baseQuery = $this->buildBaseQuery($request);

        // Apply same filters as list view
        $baseQuery = $this->applyFilters($baseQuery, $request);

        // Get all matching records for insights
        $allRecords = $baseQuery->get();
        $chip = $this->resolvedSheetChip($request);
        if (in_array($chip, ['action', 'review', 'points'], true)) {
            $allRecords = $this->filterRowsByAlertChip($allRecords, $chip);
        }

        // Calculate insights metrics
        $insights = $this->calculateInsights($allRecords);

        // Count active filters
        $activeFilterCount = $this->countActiveFilters($request);

        return view('crm.clients.sheets.eoi-roi-insights', compact('insights', 'activeFilterCount'));
    }

    /**
     * Build the base query for EOI/ROI sheet
     * Uses a standalone subquery for "latest EOI matter per client" so we never reference outer tables inside the subquery (PostgreSQL scope).
     *
     * @return Builder
     */
    protected function buildBaseQuery(Request $request)
    {
        $quote = '"';

        // Standalone subquery: one row per client_id = latest EOI matter
        $hasMatterAgent = Schema::hasColumn('client_matters', 'sel_migration_agent');
        $hasMatterResponsible = Schema::hasColumn('client_matters', 'sel_person_responsible');
        $hasMatterAssisting = Schema::hasColumn('client_matters', 'sel_person_assisting');
        $hasMatterStage = Schema::hasColumn('client_matters', 'workflow_stage_id');
        $hasWorkflowData = Schema::hasColumn('client_matters', 'eoi_workflow_data');
        $matterAgentSelect = $hasMatterAgent ? 'cm.sel_migration_agent' : 'NULL AS sel_migration_agent';
        $matterResponsibleSelect = $hasMatterResponsible ? 'cm.sel_person_responsible' : 'NULL AS sel_person_responsible';
        $matterAssistingSelect = $hasMatterAssisting ? 'cm.sel_person_assisting' : 'NULL AS sel_person_assisting';
        $matterStageSelect = $hasMatterStage ? 'cm.workflow_stage_id' : 'NULL AS workflow_stage_id';
        $matterWorkflowDataSelect = $hasWorkflowData ? 'cm.eoi_workflow_data' : 'NULL AS eoi_workflow_data';

        $latestEoiMatterSql = "
            SELECT DISTINCT ON (cm.client_id)
                cm.client_id,
                cm.client_unique_matter_no,
                cm.id AS matter_id,
                cm.office_id,
                cm.deadline,
                {$matterAgentSelect},
                {$matterResponsibleSelect},
                {$matterAssistingSelect},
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

        $hasIsPinned = Schema::hasColumn('client_eoi_references', 'is_pinned');
        $aliasQuote = '"';
        $selects = [
            'eoi.id as eoi_id',
            DB::raw("eoi.{$quote}EOI_number{$quote} as {$aliasQuote}EOI_number{$aliasQuote}"),
            DB::raw("eoi.{$quote}EOI_occupation{$quote} as {$aliasQuote}EOI_occupation{$aliasQuote}"),
            DB::raw("eoi.{$quote}EOI_point{$quote} as individual_points"),
            DB::raw("eoi.{$quote}EOI_submission_date{$quote} as {$aliasQuote}EOI_submission_date{$aliasQuote}"),
            DB::raw("eoi.{$quote}EOI_ROI{$quote} as {$aliasQuote}EOI_ROI{$aliasQuote}"),
            'eoi.eoi_status',
            'eoi.eoi_subclasses',
            'eoi.eoi_states',
            DB::raw("eoi.{$quote}EOI_state{$quote} as {$aliasQuote}EOI_state{$aliasQuote}"),
            'eoi.client_id',
            'admins.first_name',
            'admins.last_name',
            'admins.marital_status',
            'admins.client_id as crm_client_ref',
            'latest_eoi_matter.client_unique_matter_no as matter_id',
            'latest_eoi_matter.matter_id as matter_internal_id',
            'latest_eoi_matter.office_id',
            'latest_eoi_matter.deadline',
            'latest_eoi_matter.sel_migration_agent as officer_agent_id',
            'latest_eoi_matter.sel_person_responsible as officer_responsible_id',
            'latest_eoi_matter.sel_person_assisting as person_assisting_id',
            'latest_eoi_matter.workflow_stage_id',
            'latest_eoi_matter.eoi_workflow_data',
        ];
        if (Schema::hasColumn('client_eoi_references', 'roi_required')) {
            $selects[] = 'eoi.roi_required';
        }
        if (Schema::hasColumn('admins', 'followup_date')) {
            $selects[] = 'admins.followup_date as client_followup_date';
        }
        if ($hasIsPinned) {
            array_unshift($selects, 'eoi.is_pinned');
        }
        if (Schema::hasColumn('client_eoi_references', 'sheet_comments')) {
            $selects[] = 'eoi.sheet_comments';
        }
        foreach (['staff_verified', 'confirmation_email_sent_at', 'client_confirmation_status'] as $workflowColumn) {
            if (Schema::hasColumn('client_eoi_references', $workflowColumn)) {
                $selects[] = 'eoi.'.$workflowColumn;
            }
        }

        $query = DB::table('client_eoi_references as eoi')
            ->join('admins', 'eoi.client_id', '=', 'admins.id')
            ->join(DB::raw('('.$latestEoiMatterSql.') AS latest_eoi_matter'), 'latest_eoi_matter.client_id', '=', 'admins.id')
            ->select($selects)
            ->where('admins.is_archived', 0)
            ->whereIn('admins.type', ['client', 'lead'])
            ->whereNull('admins.is_deleted')
            ->whereNotNull('latest_eoi_matter.matter_id');

        if (Schema::hasTable('staff')) {
            $query->leftJoin('staff as officer_agent', 'officer_agent.id', '=', 'latest_eoi_matter.sel_migration_agent')
                ->leftJoin('staff as officer_responsible', 'officer_responsible.id', '=', 'latest_eoi_matter.sel_person_responsible')
                ->leftJoin('staff as person_assisting', 'person_assisting.id', '=', 'latest_eoi_matter.sel_person_assisting')
                ->addSelect([
                    DB::raw("TRIM(CONCAT(COALESCE(officer_agent.first_name, ''), ' ', COALESCE(officer_agent.last_name, ''))) as officer_agent_name"),
                    DB::raw("TRIM(CONCAT(COALESCE(officer_responsible.first_name, ''), ' ', COALESCE(officer_responsible.last_name, ''))) as officer_responsible_name"),
                    DB::raw("TRIM(CONCAT(COALESCE(person_assisting.first_name, ''), ' ', COALESCE(person_assisting.last_name, ''))) as person_assisting_name"),
                ]);
        }

        if (Schema::hasTable('branches') && Schema::hasColumn('branches', 'office_name')) {
            $query->leftJoin('branches as handling_office', 'handling_office.id', '=', 'latest_eoi_matter.office_id')
                ->addSelect('handling_office.office_name as handling_office_name');
        }

        if (Schema::hasTable('workflow_stages') && $hasMatterStage) {
            $query->leftJoin('workflow_stages as eoi_stage', 'eoi_stage.id', '=', 'latest_eoi_matter.workflow_stage_id')
                ->addSelect('eoi_stage.name as stage_name');
        } else {
            $query->addSelect(DB::raw('NULL as stage_name'));
        }

        if (Schema::hasTable('notes')) {
            $followUpSql = "
                SELECT DISTINCT ON (n.client_id)
                    n.client_id,
                    n.action_date
                FROM notes n
                WHERE n.is_action = 1
                  AND COALESCE(n.status, 0) <> 1
                  AND n.type = 'client'
                  AND n.task_group = 'Follow Up'
                ORDER BY n.client_id, n.action_date ASC NULLS LAST, n.id DESC
            ";
            $nextActionSql = "
                SELECT DISTINCT ON (n.client_id)
                    n.client_id,
                    n.title,
                    n.description
                FROM notes n
                WHERE n.is_action = 1
                  AND COALESCE(n.status, 0) <> 1
                  AND n.type = 'client'
                ORDER BY n.client_id, n.action_date ASC NULLS LAST, n.id DESC
            ";
            $query->leftJoin(DB::raw('('.$followUpSql.') AS latest_follow_up'), 'latest_follow_up.client_id', '=', 'admins.id')
                ->leftJoin(DB::raw('('.$nextActionSql.') AS latest_next_action'), 'latest_next_action.client_id', '=', 'admins.id')
                ->addSelect([
                    'latest_follow_up.action_date as follow_up_action_date',
                    'latest_next_action.title as next_action_title',
                    'latest_next_action.description as next_action_description',
                ]);
        }

        StaffClientVisibility::applyExcludeSuperAdminOnlyLockedClientsOnAdminJoin($query, 'admins');

        return $query;
    }

    /**
     * Apply filters to the query
     *
     * @param  Builder  $query
     * @return Builder
     */
    protected function applyFilters($query, Request $request)
    {
        $eoiQuote = '"';

        // State filter (JSON array contains)
        if ($request->filled('state')) {
            $states = is_array($request->input('state')) ? $request->input('state') : [$request->input('state')];
            $query->where(function ($q) use ($states) {
                foreach ($states as $state) {
                    $aliases = strtoupper((string) $state) === 'FED' || strcasecmp((string) $state, 'Federal') === 0
                        ? ['FED', 'Federal']
                        : [(string) $state];
                    foreach ($aliases as $alias) {
                        $q->orWhereRaw('eoi.eoi_states::jsonb @> ?', [json_encode([$alias])]);
                    }
                }
            });
        }

        // Search filter (client name, ID, EOI number, occupation)
        if ($request->filled('search')) {
            $search = $request->input('search');
            $searchLower = '%'.strtolower($search).'%';
            $query->where(function ($q) use ($searchLower, $eoiQuote) {
                $q->whereRaw('LOWER(admins.first_name) LIKE ?', [$searchLower])
                    ->orWhereRaw('LOWER(admins.last_name) LIKE ?', [$searchLower])
                    ->orWhereRaw("LOWER(CONCAT(COALESCE(admins.first_name, ''), ' ', COALESCE(admins.last_name, ''))) LIKE ?", [$searchLower])
                    ->orWhereRaw("LOWER(eoi.{$eoiQuote}EOI_number{$eoiQuote}) LIKE ?", [$searchLower])
                    ->orWhereRaw("LOWER(eoi.{$eoiQuote}EOI_occupation{$eoiQuote}) LIKE ?", [$searchLower])
                    ->orWhereRaw("LOWER(eoi.{$eoiQuote}EOI_ROI{$eoiQuote}) LIKE ?", [$searchLower])
                    ->orWhereRaw('CAST(admins.id AS TEXT) LIKE ?', [$searchLower]);
                if (Schema::hasColumn('admins', 'client_id')) {
                    $q->orWhereRaw('LOWER(CAST(admins.client_id AS TEXT)) LIKE ?', [$searchLower]);
                }
                if (Schema::hasTable('notes')) {
                    $q->orWhereRaw('LOWER(COALESCE(latest_next_action.title, \'\')) LIKE ?', [$searchLower])
                        ->orWhereRaw('LOWER(COALESCE(latest_next_action.description, \'\')) LIKE ?', [$searchLower]);
                }
            });
        }

        if ($request->filled('stage')) {
            $this->applyStageFilter($query, (string) $request->input('stage'));
        }

        $this->applyMatterAssigneeFilters($query, $request);

        if ($request->filled('officer')) {
            $officer = (string) $request->input('officer');
            if ($officer === 'unassigned') {
                $query->whereNull('latest_eoi_matter.sel_migration_agent')
                    ->whereNull('latest_eoi_matter.sel_person_responsible');
            } else {
                $query->where(function ($q) use ($officer) {
                    $q->where('latest_eoi_matter.sel_migration_agent', $officer)
                        ->orWhere('latest_eoi_matter.sel_person_responsible', $officer);
                });
            }
        }

        $this->applyChipFilter($query, $this->resolvedSheetChip($request));

        return $query;
    }

    protected function applyMatterAssigneeFilters(Builder $query, Request $request): void
    {
        $this->applyNullableMatterIdFilter(
            $query,
            $request,
            'handling_office',
            'latest_eoi_matter.office_id',
            Schema::hasColumn('client_matters', 'office_id')
        );
        $this->applyNullableMatterIdFilter(
            $query,
            $request,
            'migration_agent',
            'latest_eoi_matter.sel_migration_agent',
            Schema::hasColumn('client_matters', 'sel_migration_agent')
        );
        $this->applyNullableMatterIdFilter(
            $query,
            $request,
            'person_responsible',
            'latest_eoi_matter.sel_person_responsible',
            Schema::hasColumn('client_matters', 'sel_person_responsible')
        );
        $this->applyNullableMatterIdFilter(
            $query,
            $request,
            'person_assisting',
            'latest_eoi_matter.sel_person_assisting',
            Schema::hasColumn('client_matters', 'sel_person_assisting')
        );
    }

    protected function applyNullableMatterIdFilter(
        Builder $query,
        Request $request,
        string $input,
        string $column,
        bool $columnExists
    ): void {
        if (! $columnExists || ! $request->filled($input)) {
            return;
        }

        $value = (string) $request->input($input);
        if ($value === 'unassigned') {
            $query->whereNull($column);

            return;
        }

        if (! ctype_digit($value)) {
            return;
        }

        $query->where($column, (int) $value);
    }

    /**
     * @param  Collection<int, Staff>  $assignableStaff
     * @return Collection<int, Staff>
     */
    protected function assigneeFilterStaff(string $column, Collection $assignableStaff): Collection
    {
        if (! Schema::hasTable('staff') || ! Schema::hasColumn('client_matters', $column)) {
            return $assignableStaff;
        }

        $assignedIds = DB::table('client_matters')
            ->where('matter_status', 1)
            ->whereNotNull($column)
            ->distinct()
            ->pluck($column)
            ->map(fn ($id) => (int) $id)
            ->filter();

        $missingIds = $assignedIds->diff($assignableStaff->pluck('id')->map(fn ($id) => (int) $id));
        if ($missingIds->isEmpty()) {
            return $assignableStaff;
        }

        $extraStaff = Staff::query()
            ->whereIn('id', $missingIds->all())
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name']);

        return $assignableStaff
            ->concat($extraStaff)
            ->sortBy(fn (Staff $staff) => mb_strtolower(trim($staff->first_name.' '.$staff->last_name)))
            ->values();
    }

    /**
     * Apply sorting to the query
     *
     * @param  Builder  $query
     * @return Builder
     */
    protected function applySorting($query, Request $request)
    {
        $eoiQuote = '"';

        $this->applySearchNameRanking($query, $request);

        // First priority: pinned items (is_pinned DESC) - only when column exists
        if (Schema::hasColumn('client_eoi_references', 'is_pinned')) {
            $query->orderByRaw('CASE WHEN COALESCE(eoi.is_pinned, false) = true THEN 1 ELSE 0 END DESC');
        }

        // Secondary: nearest deadline first, nulls last
        $query->orderByRaw('latest_eoi_matter.deadline ASC NULLS LAST');

        $sortBy = $this->resolvedSheetSort($request);
        if (! $request->filled('sort')) {
            $this->applySheetSort($query, $sortBy);

            return $query;
        }

        $sortField = $request->get('sort', 'submission_date');
        $sortDirection = $request->get('direction', 'desc');

        // Validate direction
        if (! in_array(strtolower($sortDirection), ['asc', 'desc'])) {
            $sortDirection = 'desc';
        }
        $dir = strtolower($sortDirection) === 'asc' ? 'asc' : 'desc';

        // Map sort fields to actual columns (use raw SQL for eoi mixed-case columns)
        $sortableFieldsRaw = [
            'eoi_number' => "eoi.{$eoiQuote}EOI_number{$eoiQuote}",
            'client_name' => 'admins.first_name',
            'occupation' => "eoi.{$eoiQuote}EOI_occupation{$eoiQuote}",
            'individual_points' => "eoi.{$eoiQuote}EOI_point{$eoiQuote}",
            'marital_status' => 'admins.marital_status',
            'eoi_status' => 'eoi.eoi_status',
            'submission_date' => "eoi.{$eoiQuote}EOI_submission_date{$eoiQuote}",
            'deadline' => 'latest_eoi_matter.deadline',
        ];

        $actualSortField = $sortableFieldsRaw[$sortField] ?? "eoi.{$eoiQuote}EOI_submission_date{$eoiQuote}";
        $query->orderByRaw($actualSortField.' '.$dir);

        return $query;
    }

    /**
     * When searching, put client-name matches ahead of next-action or EOI-field matches.
     *
     * @param  Builder  $query
     */
    protected function applySearchNameRanking($query, Request $request): void
    {
        if (! $request->filled('search')) {
            return;
        }

        $search = mb_strtolower(trim((string) $request->input('search')));
        if ($search === '') {
            return;
        }

        $fullNameSql = "LOWER(CONCAT(COALESCE(admins.first_name, ''), ' ', COALESCE(admins.last_name, '')))";
        $firstNameSql = 'LOWER(COALESCE(admins.first_name, \'\'))';
        $lastNameSql = 'LOWER(COALESCE(admins.last_name, \'\'))';
        $startsWith = $search.'%';
        $contains = '%'.$search.'%';

        $query->orderByRaw(
            'CASE'
            .' WHEN '.$fullNameSql.' = ? THEN 0'
            .' WHEN '.$firstNameSql.' = ? OR '.$lastNameSql.' = ? THEN 1'
            .' WHEN '.$firstNameSql.' LIKE ? OR '.$lastNameSql.' LIKE ? OR '.$fullNameSql.' LIKE ? THEN 2'
            .' WHEN '.$firstNameSql.' LIKE ? OR '.$lastNameSql.' LIKE ? OR '.$fullNameSql.' LIKE ? THEN 3'
            .' ELSE 4 END ASC',
            [$search, $search, $search, $startsWith, $startsWith, $startsWith, $contains, $contains, $contains]
        );
    }

    protected function applySheetSort(Builder $query, string $sortBy): void
    {
        $eoiQuote = '"';
        $followUpSql = Schema::hasTable('notes')
            ? 'COALESCE(latest_follow_up.action_date, admins.followup_date)'
            : (Schema::hasColumn('admins', 'followup_date') ? 'admins.followup_date' : 'NULL');

        match ($sortBy) {
            'name' => $query->orderBy('admins.first_name')->orderBy('admins.last_name'),
            'stage' => Schema::hasTable('workflow_stages')
                ? $query->orderByRaw('COALESCE(eoi_stage.sort_order, eoi_stage.id, 999) ASC')
                : $query->orderBy('latest_eoi_matter.workflow_stage_id'),
            'follow' => $query->orderByRaw($followUpSql.' ASC NULLS LAST'),
            'points' => $query->orderByRaw("eoi.{$eoiQuote}EOI_point{$eoiQuote} DESC NULLS LAST"),
            'urgent' => $query->orderByRaw($followUpSql.' ASC NULLS LAST')
                ->orderByRaw('latest_eoi_matter.deadline ASC NULLS LAST'),
            default => $query->orderByRaw("eoi.{$eoiQuote}EOI_submission_date{$eoiQuote} DESC"),
        };
    }

    /**
     * @return list<string>
     */
    protected function sheetSortOptions(): array
    {
        return ['submission', 'urgent', 'name', 'stage', 'follow', 'points'];
    }

    protected function resolvedSheetSort(Request $request): string
    {
        $sortBy = (string) $request->input('sort_by', 'urgent');
        if (! in_array($sortBy, $this->sheetSortOptions(), true)) {
            return 'urgent';
        }

        return $sortBy;
    }

    protected function applyStageFilter(Builder $query, string $stage): void
    {
        if (! Schema::hasColumn('client_matters', 'workflow_stage_id') || ! ctype_digit($stage)) {
            return;
        }

        $stageId = (int) $stage;
        if (! array_key_exists($stageId, EoiRoiWorkflowStages::sheetFilterStages())) {
            return;
        }

        $query->where('latest_eoi_matter.workflow_stage_id', $stageId);
    }

    protected function applyChipFilter(Builder $query, string $chip): void
    {
        $closed = EoiRoiSheetPresenter::closedStatuses();
        $closedStageId = $this->sheetStageIdByName('File Closed');
        $monitorStageId = $this->sheetStageIdByName('Awaiting Invitation & Monitoring');

        match ($chip) {
            'active' => $closedStageId
                ? $query->where(function ($q) use ($closedStageId) {
                    $q->whereNull('latest_eoi_matter.workflow_stage_id')
                        ->orWhere('latest_eoi_matter.workflow_stage_id', '!=', $closedStageId);
                })
                : $query->where(function ($q) use ($closed) {
                    $q->whereNotIn('eoi.eoi_status', $closed)->orWhereNull('eoi.eoi_status');
                }),
            'monitor' => $monitorStageId
                ? $query->where('latest_eoi_matter.workflow_stage_id', $monitorStageId)
                : $query->where('eoi.eoi_status', 'submitted'),
            'invited' => $query->where('eoi.eoi_status', 'invited'),
            'ne' => $this->applyNotEligibleFilter($query),
            'closed' => $closedStageId
                ? $query->where('latest_eoi_matter.workflow_stage_id', $closedStageId)
                : $query->whereIn('eoi.eoi_status', $closed),
            'action', 'review', 'points' => $closedStageId
                ? $query->where(function ($q) use ($closedStageId) {
                    $q->whereNull('latest_eoi_matter.workflow_stage_id')
                        ->orWhere('latest_eoi_matter.workflow_stage_id', '!=', $closedStageId);
                })
                : $query->where(function ($q) use ($closed) {
                    $q->whereNotIn('eoi.eoi_status', $closed)->orWhereNull('eoi.eoi_status');
                }),
            default => null,
        };
    }

    protected function resolvedSheetChip(Request $request): string
    {
        $chip = (string) $request->input('chip', 'active');
        if (! array_key_exists($chip, EoiRoiSheetPresenter::chips())) {
            return 'active';
        }

        return $chip;
    }

    protected function sheetStageIdByName(string $name): ?int
    {
        foreach (EoiRoiWorkflowStages::sheetFilterStages() as $id => $label) {
            if (strcasecmp((string) $label, $name) === 0) {
                return (int) $id;
            }
        }

        return null;
    }

    protected function applyNotEligibleFilter(Builder $query): void
    {
        if (! Schema::hasColumn('client_matters', 'eoi_workflow_data')) {
            $query->whereRaw('1 = 0');

            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'pgsql') {
            $query->where(function ($q) {
                $q->whereRaw("COALESCE(latest_eoi_matter.eoi_workflow_data::jsonb -> 'ne', 'null'::jsonb) <> 'null'::jsonb")
                    ->orWhereRaw("LOWER(COALESCE(latest_eoi_matter.eoi_workflow_data::jsonb ->> 'not_eligible', '')) IN ('1', 'true', 'yes')");
            });

            return;
        }

        $query->where(function ($q) {
            $q->whereRaw("json_extract(latest_eoi_matter.eoi_workflow_data, '$.ne') IS NOT NULL")
                ->orWhereRaw("LOWER(COALESCE(json_extract(latest_eoi_matter.eoi_workflow_data, '$.not_eligible'), '')) IN ('1', 'true', 'yes')");
        });
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return Collection<int, object>
     */
    protected function filterRowsByAlertChip(Collection $rows, string $chip): Collection
    {
        $alertsByClient = $this->sheetAlertsForRows($rows);

        return $rows->filter(function ($row) use ($chip, $alertsByClient) {
            $alerts = $alertsByClient[(int) $row->client_id] ?? [];
            if (EoiRoiSheetPresenter::isNotEligible(data_get($row, 'eoi_workflow_data'))) {
                $alerts = array_values(array_filter(
                    $alerts,
                    fn (array $alert) => in_array($alert['key'] ?? '', ['follow', 'task'], true)
                ));
            }

            return match ($chip) {
                'action' => collect($alerts)->contains(fn (array $alert) => (int) ($alert['severity'] ?? 0) >= 2),
                'review' => collect($alerts)->contains(fn (array $alert) => in_array($alert['key'] ?? '', ['review', 'follow'], true)),
                'points' => collect($alerts)->contains(fn (array $alert) => in_array($alert['key'] ?? '', ['points', 'verify'], true)),
                default => true,
            };
        })->values();
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array<int, list<array{severity: int, key: string, text: string, tab: string, date: string}>>
     */
    protected function sheetAlertsForRows(Collection $rows): array
    {
        $clientIds = $rows->pluck('client_id')->map(fn ($id) => (int) $id)->unique()->filter()->values()->all();
        if ($clientIds === []) {
            return [];
        }

        $clients = Admin::query()
            ->whereIn('id', $clientIds)
            ->with(['eoiReferences', 'qualifications', 'experiences', 'testScores', 'occupations', 'partner', 'clientMatters'])
            ->get()
            ->keyBy('id');

        $tasksByMatter = $this->openSheetTasksByMatter(
            $rows->pluck('matter_internal_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all()
        );

        $today = Carbon::today();
        $alertsByClient = [];
        foreach ($rows->unique('client_id') as $row) {
            $clientId = (int) $row->client_id;
            $client = $clients->get($clientId);
            $alerts = [];
            if ($client instanceof Admin) {
                try {
                    $alerts = $this->tabAlerts->forClient($client);
                } catch (\Throwable) {
                    $alerts = [];
                }
            }

            $alerts = array_merge(
                $alerts,
                $this->sheetReviewAlerts($row, $today),
                $this->sheetTaskAlerts($row, $tasksByMatter, $today)
            );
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
    protected function openSheetTasksByMatter(array $matterIds): array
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
    protected function sheetReviewAlerts(object $row, Carbon $today): array
    {
        $stageName = (string) (data_get($row, 'stage_name') ?? '');
        if (strcasecmp($stageName, 'Awaiting Invitation & Monitoring') !== 0) {
            return [];
        }

        $workflowData = data_get($row, 'eoi_workflow_data');
        if (is_string($workflowData) && $workflowData !== '') {
            $decoded = json_decode($workflowData, true);
            $workflowData = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($workflowData)) {
            return [];
        }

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
    protected function sheetTaskAlerts(object $row, array $tasksByMatter, Carbon $today): array
    {
        $matterId = (int) (data_get($row, 'matter_internal_id') ?? 0);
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

    protected function calculatedPointsMismatch(object $row, mixed $eoi = null): ?string
    {
        $recorded = data_get($row, 'individual_points');
        if ($recorded === null || $recorded === '') {
            return null;
        }

        $eoi = $eoi instanceof ClientEoiReference
            ? $eoi
            : ClientEoiReference::query()->find((int) data_get($row, 'eoi_id'));
        $client = Admin::query()->find((int) data_get($row, 'client_id'));
        if (! $eoi || ! $client) {
            return null;
        }

        $subclasses = $eoi->eoi_subclasses;
        if (! is_array($subclasses) || $subclasses === []) {
            $subclasses = filled($eoi->EOI_subclass) ? [(string) $eoi->EOI_subclass] : [];
        }
        if ($subclasses === []) {
            return null;
        }

        try {
            $calculated = [];
            foreach ($subclasses as $subclass) {
                $result = $this->pointsService->compute($client, (string) $subclass, 6);
                $calculated[] = (int) ($result['total'] ?? 0);
            }
        } catch (\Throwable) {
            return null;
        }

        if (in_array((int) $recorded, $calculated, true)) {
            return null;
        }

        return implode(' / ', $calculated);
    }

    /**
     * Calculate partner points for a client (Single = 10, partner citizen/PR = 10, partner skills = 10, partner English = 5, else 0).
     * For subclass 189: skilled partner requires occupation on MLTSSL; no Competent English = 0.
     *
     * @param  int  $clientId
     * @param  string|null  $subclass  EOI subclass (189, 190, 491) for 189 MLTSSL rule
     * @return int|null
     */
    protected function calculatePartnerPoints($clientId, ?string $subclass = null)
    {
        try {
            $client = Admin::find($clientId);
            if (! $client) {
                return null;
            }

            return $this->pointsService->getPartnerPoints($client, $subclass);
        } catch (\Exception $e) {
            Log::error('Error calculating partner points', [
                'client_id' => $clientId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Calculate insights metrics from records
     *
     * @param  Collection  $records
     * @return array
     */
    protected function calculateInsights($records)
    {
        $insights = [
            'total_records' => $records->count(),
            'by_status' => [],
            'by_subclass' => [],
            'by_state' => [],
            'avg_individual_points' => 0,
            'recent_submissions_7d' => 0,
            'recent_submissions_30d' => 0,
            'submissions_by_month' => [],
        ];

        if ($records->isEmpty()) {
            return $insights;
        }

        // By status
        $insights['by_status'] = $records->groupBy('eoi_status')
            ->map(function ($group) {
                return $group->count();
            })
            ->toArray();

        // By subclass (unnest JSON arrays)
        $subclassCounts = [];
        foreach ($records as $record) {
            $subclasses = json_decode($record->eoi_subclasses, true) ?? [];
            foreach ($subclasses as $subclass) {
                $subclassCounts[$subclass] = ($subclassCounts[$subclass] ?? 0) + 1;
            }
        }
        $insights['by_subclass'] = $subclassCounts;

        // By state (unnest JSON arrays)
        $stateCounts = [];
        foreach ($records as $record) {
            $states = json_decode($record->eoi_states, true) ?? [];
            foreach ($states as $state) {
                $stateCounts[$state] = ($stateCounts[$state] ?? 0) + 1;
            }
        }
        $insights['by_state'] = $stateCounts;

        // Average individual points (cast to float in case DB returns strings)
        $pointsSum = $records->sum(function ($record) {
            $v = $record->individual_points ?? 0;

            return is_numeric($v) ? (float) $v : 0;
        });
        $pointsCount = $records->filter(function ($record) {
            return $record->individual_points !== null && $record->individual_points !== '' && is_numeric($record->individual_points);
        })->count();
        $insights['avg_individual_points'] = $pointsCount > 0 ? round($pointsSum / $pointsCount, 1) : 0;

        // Recent submissions
        $now = Carbon::now();
        $insights['recent_submissions_7d'] = $records->filter(function ($record) use ($now) {
            return $record->EOI_submission_date && Carbon::parse($record->EOI_submission_date)->greaterThanOrEqualTo($now->copy()->subDays(7));
        })->count();

        $insights['recent_submissions_30d'] = $records->filter(function ($record) use ($now) {
            return $record->EOI_submission_date && Carbon::parse($record->EOI_submission_date)->greaterThanOrEqualTo($now->copy()->subDays(30));
        })->count();

        // Submissions by month (last 6 months)
        $monthlySubmissions = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = $now->copy()->subMonths($i);
            $monthKey = $month->format('Y-m');
            $monthLabel = $month->format('M Y');

            $count = $records->filter(function ($record) use ($month) {
                return $record->EOI_submission_date &&
                       Carbon::parse($record->EOI_submission_date)->format('Y-m') === $month->format('Y-m');
            })->count();

            $monthlySubmissions[$monthLabel] = $count;
        }
        $insights['submissions_by_month'] = $monthlySubmissions;

        return $insights;
    }

    /**
     * Count active filters
     *
     * @return int
     */
    protected function countActiveFilters(Request $request)
    {
        $filters = ['state', 'search', 'stage', 'officer', 'handling_office', 'migration_agent', 'person_responsible', 'person_assisting'];
        $count = ($request->filled('chip') && $request->input('chip') !== 'active') ? 1 : 0;
        if ($request->filled('sort_by') && $request->input('sort_by') !== 'urgent') {
            $count++;
        }

        foreach ($filters as $filter) {
            if ($request->filled($filter)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Get first subclass from EOI row (for points calculation context)
     */
    protected function getFirstSubclassFromRow(object $row): ?string
    {
        $raw = $row->eoi_subclasses ?? null;
        if ($raw === null) {
            return null;
        }
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($decoded) || empty($decoded)) {
            return null;
        }

        return $decoded[0];
    }

    /**
     * Get formatted warnings text for a client (English expiry, age bracket, employment) for Comments column
     */
    protected function getWarningsTextForClient(int $clientId, ?string $subclass): string
    {
        try {
            $client = Admin::with(['testScores', 'qualifications', 'experiences', 'partner', 'occupations'])
                ->find($clientId);
            if (! $client) {
                return '';
            }
            $result = $this->pointsService->compute($client, $subclass, 6);
            $warnings = $result['warnings'] ?? [];

            return $this->formatWarningsForDisplay($warnings);
        } catch (\Throwable $e) {
            Log::warning('EoiRoiSheet: failed to get warnings for client', [
                'client_id' => $clientId,
                'error' => $e->getMessage(),
            ]);

            return '';
        }
    }

    /**
     * Format warnings array as a single line for display in Comments column
     */
    protected function formatWarningsForDisplay(array $warnings): string
    {
        if (empty($warnings)) {
            return '';
        }
        $messages = array_map(function ($w) {
            return $w['message'] ?? '';
        }, $warnings);

        return implode(' | ', array_filter($messages));
    }

    /**
     * Staff verifies EOI details
     *
     * @param  int  $eoiId
     * @return JsonResponse
     */
    public function verifyByStaff(Request $request, int|string $eoiId)
    {
        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet('eoi-roi')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        try {
            $eoi = ClientEoiReference::findOrFail($eoiId);
            $client = Admin::with(['qualifications', 'experiences', 'testScores', 'occupations', 'partner'])
                ->find($eoi->client_id);

            // Update verification fields
            $eoi->staff_verified = true;
            $eoi->confirmation_date = Carbon::now();
            $eoi->checked_by = auth()->guard('admin')->id();
            if ($client) {
                $this->fingerprint->storeHash($client, $eoi);
            }
            $eoi->save();

            // Log activity
            $this->logActivity(
                $eoi->client_id,
                'EOI Verified by Staff',
                'EOI details verified by '.auth()->guard('admin')->user()->first_name.' '.auth()->guard('admin')->user()->last_name.
                ' for EOI #'.$eoi->EOI_number,
                'eoi_verification'
            );

            return response()->json([
                'success' => true,
                'message' => 'EOI details verified successfully. You can now send confirmation email to the client.',
                'confirmation_date' => $eoi->confirmation_date->format('d/m/Y H:i'),
                'checked_by' => auth()->guard('admin')->user()->first_name.' '.auth()->guard('admin')->user()->last_name,
            ]);

        } catch (\Exception $e) {
            Log::error('Error verifying EOI', [
                'eoi_id' => $eoiId,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => 'Error verifying EOI details'], 500);
        }
    }

    /**
     * Send confirmation email to client
     *
     * @param  int  $eoiId
     * @return JsonResponse
     */
    public function sendConfirmationEmail(Request $request, int|string $eoiId)
    {
        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet('eoi-roi')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        try {
            $eoi = ClientEoiReference::with('client')->findOrFail($eoiId);

            // Check if staff has verified first
            if (! $eoi->staff_verified) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please verify the EOI details first before sending to client.',
                ], 400);
            }

            // Check if client exists and has email
            if (! $eoi->client || ! $eoi->client->email) {
                return response()->json([
                    'success' => false,
                    'message' => 'Client email not found. Please update client email first.',
                ], 400);
            }

            // Generate unique token for confirmation
            $token = Str::random(64);
            $eoi->client_confirmation_token = $token;
            $eoi->confirmation_email_sent_at = Carbon::now();
            $eoi->client_confirmation_status = 'pending';
            $eoi->save();

            // Get EOI/Points/ROI visa documents to attach (per-EOI or shared)
            $attachmentsData = $this->getEoiRelatedAttachments($eoi->client, $eoi);
            $attachmentLabels = $attachmentsData['labels'];
            $attachments = $attachmentsData['attachments'];

            $subject = EoiConfirmationSubject::make(
                $eoi,
                EoiConfirmationSubject::ourReference($eoi->client)
            );

            $eoiSend = $this->emailConfigService->getEoiSendContext($eoi->client_id);
            $eoiFromConfig = $eoiSend['from'];
            $mail = new EoiConfirmationMail(
                $eoi,
                $eoi->client,
                $token,
                $attachments,
                $attachmentLabels,
                $subject
            );

            if ($eoiFromConfig) {
                $mail->from(
                    $eoiFromConfig['from_address'],
                    $eoiFromConfig['from_name'] ?? config('mail.from.name')
                );
            }

            app(SystemEmailLogService::class)->logAndSendMailable([
                'category' => 'eoi',
                'from_mail' => is_array($eoiFromConfig) ? ($eoiFromConfig['from_address'] ?? config('mail.from.address')) : config('mail.from.address'),
                'to_mail' => $eoi->client->email,
                'subject' => $subject,
                'client_id' => $eoi->client_id,
                'user_id' => auth('admin')->id(),
            ], $mail, $eoi->client->email, $eoiSend['mailer']);

            // Log activity
            $this->logActivity(
                $eoi->client_id,
                'EOI Confirmation Email Sent',
                'Confirmation email sent to '.$eoi->client->email.' for EOI #'.$eoi->EOI_number,
                'email'
            );

            return response()->json([
                'success' => true,
                'message' => 'Confirmation email sent successfully to '.$eoi->client->email,
                'sent_at' => $eoi->confirmation_email_sent_at?->toIso8601String() ?? now()->toIso8601String(),
            ]);

        } catch (\Exception $e) {
            Log::error('Error sending confirmation email', [
                'eoi_id' => $eoiId,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => 'Error sending confirmation email'], 500);
        }
    }

    /**
     * Get visa documents from EOI Summary, Points Summary, ROI Draft categories for email attachment.
     * Prefers per-EOI categories (e.g. "EOI Summary - E0121253652") when present; otherwise shared.
     *
     * @return array{attachments: array<int, array{data: string, name: string, mime: string}>, labels: array<int, string>}
     */
    protected function getEoiRelatedAttachments(Admin $client, ClientEoiReference $eoiReference): array
    {
        $eoiNumber = $eoiReference->EOI_number ?? '';
        $bases = ['EOI Summary', 'Points Summary', 'ROI Draft'];

        $categoryIds = [];
        foreach ($bases as $base) {
            $perEoiTitle = $eoiNumber ? ($base.' - '.$eoiNumber) : null;
            $perEoi = $perEoiTitle ? VisaDocumentType::where('status', 1)->where('title', $perEoiTitle)
                ->where(function ($q) use ($client) {
                    $q->whereNull('client_id')->orWhere('client_id', $client->id);
                })->first() : null;
            $shared = VisaDocumentType::where('status', 1)->where('title', $base)
                ->where(function ($q) use ($client) {
                    $q->whereNull('client_id')->orWhere('client_id', $client->id);
                })->first();
            $chosen = $perEoi ?? $shared;
            if ($chosen) {
                $categoryIds[] = $chosen->id;
            }
        }

        if (empty($categoryIds)) {
            return ['attachments' => [], 'labels' => []];
        }

        $categories = VisaDocumentType::whereIn('id', $categoryIds)->pluck('title', 'id')->toArray();
        $documents = Document::where('client_id', $client->id)
            ->where('doc_type', 'visa')
            ->whereIn('folder_name', $categoryIds)
            ->whereNull('not_used_doc')
            ->where('type', 'client')
            ->whereNotNull('myfile')
            ->orderBy('folder_name')
            ->orderBy('created_at')
            ->get();

        $attachments = [];
        $labelsUsed = [];

        foreach ($documents as $doc) {
            $categoryTitle = $categories[$doc->folder_name] ?? 'Document';
            if (! in_array($categoryTitle, $labelsUsed, true)) {
                $labelsUsed[] = $categoryTitle;
            }

            $s3Key = null;
            if (! empty($doc->myfile) && (str_starts_with($doc->myfile, 'http'))) {
                $path = parse_url($doc->myfile, PHP_URL_PATH);
                if ($path) {
                    $s3Key = ltrim(urldecode($path), '/');
                }
            }
            if (empty($s3Key) && ! empty($doc->myfile_key)) {
                $s3Key = $client->id.'/visa/'.$doc->myfile_key;
            }
            if (empty($s3Key)) {
                continue;
            }

            try {
                if (! Storage::disk('s3')->exists($s3Key)) {
                    Log::warning('EOI attachment: S3 file not found', ['key' => $s3Key, 'doc_id' => $doc->id]);

                    continue;
                }
                $data = Storage::disk('s3')->get($s3Key);
            } catch (\Throwable $e) {
                Log::warning('EOI attachment: failed to get S3 file', ['key' => $s3Key, 'error' => $e->getMessage()]);

                continue;
            }

            $ext = strtolower($doc->filetype ?? pathinfo($doc->myfile_key ?? '', PATHINFO_EXTENSION) ?: 'pdf');
            $mimeMap = [
                'pdf' => 'application/pdf',
                'doc' => 'application/msword',
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'xls' => 'application/vnd.ms-excel',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png',
            ];
            $mime = $mimeMap[$ext] ?? 'application/octet-stream';

            $fileName = $doc->file_name ?: ('document_'.$doc->id);
            $displayName = $categoryTitle.' - '.$fileName.(str_contains($fileName, '.') ? '' : '.'.$ext);
            $attachments[] = [
                'data' => $data,
                'name' => $displayName,
                'mime' => $mime,
            ];
        }

        return ['attachments' => $attachments, 'labels' => $labelsUsed];
    }

    /**
     * Client confirms EOI details (public route)
     *
     * @param  string  $token
     * @return View
     */
    public function showConfirmationPage($token)
    {
        $eoi = ClientEoiReference::with('client')->where('client_confirmation_token', $token)->firstOrFail();
        $eoi->eoi_status = $this->expireSubmittedEois->effectiveStatus($eoi->eoi_status, $eoi->EOI_submission_date);

        return view('crm.clients.sheets.eoi-client-confirmation', [
            'eoi' => $eoi,
            'token' => $token,
            'action' => 'confirm',
        ]);
    }

    /**
     * Client requests amendment (public route)
     *
     * @param  string  $token
     * @return View
     */
    public function showAmendmentPage($token)
    {
        $eoi = ClientEoiReference::with('client')->where('client_confirmation_token', $token)->firstOrFail();
        $eoi->eoi_status = $this->expireSubmittedEois->effectiveStatus($eoi->eoi_status, $eoi->EOI_submission_date);

        return view('crm.clients.sheets.eoi-client-confirmation', [
            'eoi' => $eoi,
            'token' => $token,
            'action' => 'amend',
        ]);
    }

    /**
     * Process client confirmation
     *
     * @param  string  $token
     * @return RedirectResponse
     */
    public function processClientConfirmation(Request $request, $token)
    {
        try {
            $eoi = ClientEoiReference::with('client')->where('client_confirmation_token', $token)->firstOrFail();

            // Reject replay / status flip; keep token so success page and staff
            // resolve-amendment → pending (same link) continue to work.
            if (in_array($eoi->client_confirmation_status, ['confirmed', 'amendment_requested'], true)) {
                return redirect()->route('client.eoi.success', ['token' => $token])
                    ->with('success', 'This confirmation link has already been used.');
            }

            $action = $request->input('action');

            if ($action === 'confirm') {
                // Client confirms details
                $eoi->client_confirmation_status = 'confirmed';
                $eoi->client_last_confirmation = Carbon::now();
                $eoi->save();

                // Log activity
                $this->logActivity(
                    $eoi->client_id,
                    'EOI Details Confirmed by Client',
                    'Client confirmed EOI details for EOI #'.$eoi->EOI_number,
                    'eoi_confirmation'
                );

                EoiClientConfirmationNotificationService::notifyStaff($eoi, 'confirmation');

                return redirect()->route('client.eoi.success', ['token' => $token])
                    ->with('success', 'Thank you! Your EOI details have been confirmed.');

            } elseif ($action === 'amend') {
                // Client requests amendments
                $request->validate([
                    'notes' => 'required|string|max:1000',
                ]);

                $eoi->client_confirmation_status = 'amendment_requested';
                $eoi->client_confirmation_notes = $request->input('notes');
                $eoi->client_last_confirmation = Carbon::now();
                $eoi->save();

                // Log activity
                $this->logActivity(
                    $eoi->client_id,
                    'EOI Amendment Requested by Client',
                    'Client requested amendments for EOI #'.$eoi->EOI_number.'. Notes: '.$request->input('notes'),
                    'eoi_amendment'
                );

                EoiClientConfirmationNotificationService::notifyStaff(
                    $eoi,
                    'amendment',
                    $request->input('notes')
                );

                return redirect()->route('client.eoi.success', ['token' => $token])
                    ->with('success', 'Thank you! Your amendment request has been submitted.');
            }

            return redirect()->back()->with('error', 'Invalid action');

        } catch (\Exception $e) {
            Log::error('Error processing client confirmation', [
                'token' => $token,
                'error' => $e->getMessage(),
            ]);

            return redirect()->back()->with('error', 'An error occurred. Please try again.');
        }
    }

    /**
     * Show success page after client confirmation
     *
     * @param  string  $token
     * @return View
     */
    public function showSuccessPage($token)
    {
        $eoi = ClientEoiReference::with('client')->where('client_confirmation_token', $token)->firstOrFail();

        return view('crm.clients.sheets.eoi-confirmation-success', ['eoi' => $eoi]);
    }

    /**
     * Log activity to activities_logs table
     *
     * @param  int  $clientId
     * @param  string  $subject
     * @param  string  $description
     * @param  string  $activityType
     * @return void
     */
    protected function logActivity($clientId, $subject, $description, $activityType = 'note')
    {
        try {
            ActivitiesLog::create([
                'client_id' => $clientId,
                'created_by' => auth()->guard('admin')->check() ? auth()->guard('admin')->id() : null,
                'subject' => $subject,
                'description' => $description,
                'activity_type' => $activityType,
                'task_status' => 0, // Required NOT NULL field - 0 for non-task activities
                'pin' => 0, // Required NOT NULL field
            ]);
        } catch (\Exception $e) {
            Log::error('Error logging activity', [
                'client_id' => $clientId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Save an editable sheet field for the EOI row's client file.
     */
    public function updateSheetField(Request $request, int|string $eoiId): JsonResponse
    {
        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet('eoi-roi')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $eoiId = (int) $eoiId;
        if ($eoiId <= 0) {
            return response()->json(['success' => false, 'message' => 'Missing EOI ID'], 400);
        }

        $validated = $request->validate([
            'field' => 'required|string|in:officer,follow_up,next_action',
            'value' => 'nullable|string|max:255',
        ]);

        $eoi = DB::table('client_eoi_references')->where('id', $eoiId)->first();
        if (! $eoi) {
            return response()->json(['success' => false, 'message' => 'EOI record not found'], 404);
        }

        $staff = auth()->guard('admin')->user();
        if (! $staff instanceof Staff || ! StaffClientVisibility::canAccessClientOrLead((int) $eoi->client_id, $staff)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        try {
            $result = $this->sheetFields->update($eoiId, $validated['field'], $validated['value'] ?? null, $staff);

            return response()->json($result, $result['success'] ? 200 : 422);
        } catch (\Exception $e) {
            Log::error('EoiRoiSheet: failed to save sheet field', [
                'eoi_id' => $eoiId,
                'field' => $validated['field'],
                'error' => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => 'Could not save sheet field'], 500);
        }
    }

    /**
     * Toggle pin status for an EOI record in the sheet.
     */
    public function togglePin(Request $request, int|string $eoiId)
    {
        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet('eoi-roi')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $eoiId = (int) $eoiId;
        if (! $eoiId) {
            return response()->json(['success' => false, 'message' => 'Missing EOI ID'], 400);
        }

        try {
            $eoi = DB::table('client_eoi_references')->where('id', $eoiId)->first();
            if (! $eoi) {
                return response()->json(['success' => false, 'message' => 'EOI record not found'], 404);
            }

            $newPinStatus = ! ($eoi->is_pinned ?? false);
            DB::table('client_eoi_references')
                ->where('id', $eoiId)
                ->update([
                    'is_pinned' => $newPinStatus,
                    'updated_by' => auth()->guard('admin')->id(),
                    'updated_at' => now(),
                ]);

            return response()->json([
                'success' => true,
                'is_pinned' => $newPinStatus,
                'message' => $newPinStatus ? 'Item pinned to top' : 'Item unpinned',
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Error updating pin status: '.$e->getMessage()], 500);
        }
    }

    /**
     * Save staff sheet comment for an EOI record (separate from auto-generated warnings).
     */
    public function updateComment(Request $request, int|string $eoiId)
    {
        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet('eoi-roi')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        if (! Schema::hasColumn('client_eoi_references', 'sheet_comments')) {
            return response()->json(['success' => false, 'message' => 'Sheet comments are not available. Run migrations.'], 500);
        }

        $eoiId = (int) $eoiId;
        if ($eoiId <= 0) {
            return response()->json(['success' => false, 'message' => 'Missing EOI ID'], 400);
        }

        $comment = $request->input('comment');
        if (is_string($comment)) {
            $comment = trim($comment);
            if ($comment === '') {
                $comment = null;
            }
        } else {
            $comment = null;
        }

        if ($comment !== null && mb_strlen($comment) > 5000) {
            return response()->json(['success' => false, 'message' => 'Comment must be 5000 characters or fewer'], 422);
        }

        try {
            $eoi = DB::table('client_eoi_references')->where('id', $eoiId)->first();
            if (! $eoi) {
                return response()->json(['success' => false, 'message' => 'EOI record not found'], 404);
            }

            if (! StaffClientVisibility::canAccessClientOrLead((int) $eoi->client_id, auth()->guard('admin')->user())) {
                return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
            }

            DB::table('client_eoi_references')
                ->where('id', $eoiId)
                ->update([
                    'sheet_comments' => $comment,
                    'updated_by' => auth()->guard('admin')->id(),
                    'updated_at' => now(),
                ]);

            return response()->json([
                'success' => true,
                'message' => 'Comment saved',
                'comment' => $comment ?? '',
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Could not save comment'], 500);
        }
    }
}
