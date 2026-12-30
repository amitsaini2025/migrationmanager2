<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Branch;
use App\Models\ClientMatter;
use App\Models\Staff;
use App\Models\VisaWorkflowRequest;
use App\Models\VisaWorkflowTask;
use App\Models\WorkflowStage;
use App\Support\ArtAppealSubject;
use App\Support\CurrentVisaExpiry;
use App\Support\StaffClientVisibility;
use App\Support\VisaApplicationSheetPresenter;
use App\Support\VisaApplicationWorkflowPanel;
use App\Support\VisaSheetCategory;
use App\Support\VisaSheetLodgement;
use App\Support\VisaSheetNeedToUpdate;
use App\Support\WorkflowStageNavigation;
use App\Traits\ClientAuthorization;
use App\Traits\LogsClientActivity;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Generic controller for visa-type sheets (TR, Visitor, Student, PR, etc.).
 * Config-driven via config/sheets/visa_types.php.
 */
class VisaTypeSheetController extends Controller
{
    use ClientAuthorization;
    use LogsClientActivity;

    public const TABS = ['ongoing', 'lodged', 'checklist', 'discontinue'];

    public function __construct()
    {
        $this->middleware('auth:admin');
    }

    /**
     * Display the visa type sheet with 4 tabs.
     */
    public function index(Request $request, string $visaType, $tab = null)
    {
        $config = $this->getVisaTypeConfig($visaType);
        if (! $config) {
            abort(404, "Visa type sheet '{$visaType}' not configured.");
        }

        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet($visaType)) {
            abort(403, 'Unauthorized');
        }

        $tab = $tab ?? $request->input('tab', 'ongoing');
        if (! in_array($tab, self::TABS, true)) {
            $tab = 'ongoing';
        }

        $tabConfig = $this->getTabConfig($visaType, $tab);
        $sessionKey = $tabConfig['session_key'];

        $setupRequired = $this->isSetupRequired($config);

        if ($request->has('clear_filters')) {
            session()->forget($sessionKey);

            return redirect()->route('clients.sheets.visa-type', ['visaType' => $visaType, 'tab' => $tab]);
        }

        $request->merge($this->getFiltersFromSession($request, $sessionKey));

        if ($visaType === 'pr') {
            foreach (['branch', 'assignee', 'visa_expiry_from', 'visa_expiry_to', 'deadline_from', 'deadline_to', 'matter_type', 'refused_visa_type'] as $legacyFilter) {
                $request->query->remove($legacyFilter);
                $request->request->remove($legacyFilter);
            }
        }

        // Default to 'all' so Ongoing and other tabs show all matters when no filter is set.
        // Previously defaulted to 'me' which hid records not assigned to the current staff member.
        if (! $request->has('assignee') || $request->input('assignee') === '') {
            $request->merge(['assignee' => 'all']);
        }

        $perPage = (int) $request->get('per_page', 50);
        $allowedPerPage = [10, 25, 50, 100, 200];
        if (! in_array($perPage, $allowedPerPage, true)) {
            $perPage = 50;
        }

        if ($visaType === 'pr' && $tab === 'discontinue' && $request->input('chip') === 'active') {
            $request->query->remove('chip');
            $request->request->remove('chip');
        }

        $this->persistFiltersToSession($request, $sessionKey);

        $sheetChipWasDefaulted = false;
        if ($visaType === 'pr' && ! $request->filled('chip') && $tab !== 'discontinue') {
            $request->merge(['chip' => 'active']);
            $sheetChipWasDefaulted = true;
        }

        if ($setupRequired) {
            $rows = new LengthAwarePaginator([], 0, $perPage, 1, [
                'path' => route('clients.sheets.visa-type', ['visaType' => $visaType]),
                'pageName' => 'page',
            ]);
            $rows->appends(array_merge($request->except('page'), ['tab' => $tab]));
        } else {
            if ($tab === 'checklist') {
                $rows = $this->buildChecklistTabWithLeads($request, $config, $perPage, $visaType);
            } else {
                $query = $this->buildBaseQuery($request, $tab, $config);
                $query = $this->applyFilters($query, $request, $config);
                $query = $this->applySorting($query, $request, $tab, $config);

                $rows = $query->paginate($perPage)->appends(array_merge($request->except('page'), ['tab' => $tab]));
            }

            $rows->appends(array_merge($request->except('page'), ['tab' => $tab]));

            $rows->getCollection()->transform(function ($row) use ($config) {
                $row->is_lead = $row->is_lead ?? false;
                if (! $row->is_lead && ! empty($row->matter_internal_id)) {
                    $payments = $this->calculatePaymentsForMatter($row->client_id, $row->matter_internal_id);
                    $row->total_payment = $payments['total'];
                    $row->pending_payment = $payments['pending'];
                } else {
                    $row->total_payment = 0;
                    $row->pending_payment = 0;
                }

                if ($this->isSponsorSheet($config)) {
                    $row->sponsor_type_label = $this->sponsorTypeLabel($row->matter_nick ?? null, $config);
                    $row->sheet_urgency_date = $row->approval_end ?? null;
                }
                $urgencyDate = property_exists($row, 'sheet_urgency_date')
                    ? $row->sheet_urgency_date
                    : ($row->visa_expiry ?? null);
                $row->visa_expiry_within_week = $this->visaExpiryIsWithinDays($urgencyDate, 7);
                $row->verified_star_title = $this->verifiedStarTitle(
                    (bool) ($row->is_pinned ?? false),
                    $row->verified_by_name ?? null
                );

                return $row;
            });

            if ($this->shouldShowRelatedEmployerColumns($visaType, $config)) {
                $this->attachRelatedEmployers($rows->getCollection());
            }

            if ($tab === 'lodged' && in_array($visaType, ['tr', 'student'], true)) {
                $this->attachLodgementDates($rows->getCollection());
            }
        }

        $branches = Branch::orderBy('office_name')->get(['id', 'office_name']);
        $assignees = $this->getAssignees();
        $currentStages = $this->getCurrentStagesForTab($tab, $config);
        $matterTypes = $this->getMatterTypesForVisaType($config);
        $activeFilterCount = $this->countActiveFilters($request, $config);
        $showSponsorColumns = $this->isSponsorSheet($config);
        $showRelatedEmployerColumns = $this->shouldShowRelatedEmployerColumns($visaType, $config);
        $showRefusedVisaType = $this->hasRefusedVisaTypeFeature($config);
        $showNeedToUpdateColumn = $this->hasNeedToUpdateFeature($config);
        $needToUpdateOptions = $showNeedToUpdateColumn ? VisaSheetNeedToUpdate::options() : [];
        $refusedVisaTypeFromMatter = $showRefusedVisaType && VisaSheetCategory::derivesFromMatter($config);
        $refusedVisaTypeOptions = $showRefusedVisaType ? $this->getRefusedVisaTypeOptions($config) : [];
        $refusedVisaTypeGroups = $showRefusedVisaType ? $this->getRefusedVisaTypeGroups($config) : [];
        $refusedVisaTypeLabel = $showRefusedVisaType ? $this->getRefusedVisaTypeLabel($config) : '';
        $refusedVisaTypeSuggestRules = $showRefusedVisaType ? $this->getRefusedVisaTypeSuggestRules($config) : [];
        $refusedVisaTypeSheetEditable = $showRefusedVisaType
            && ($config['refused_visa_type_sheet_editable'] ?? true) !== false;

        if ($visaType === 'pr') {
            $this->attachVisaApplicationSheetRows($rows->getCollection());
            $personResponsibleStaff = $this->visaApplicationSheetStaff('sel_person_responsible');
            $personAssistingStaff = $this->visaApplicationSheetStaff('sel_person_assisting');
            $handlingOffices = $branches;
            $visaSubclasses = VisaApplicationSheetPresenter::subclasses();
            $nominatingStates = VisaApplicationSheetPresenter::states();
            $sheetChipCounts = $setupRequired
                ? []
                : $this->visaApplicationSheetChipCounts($request, $tab, $config, $visaType);
            $sheetChips = VisaApplicationSheetPresenter::visibleChips($sheetChipCounts);
            $sheetSortOptions = VisaApplicationSheetPresenter::sortOptions();
            $sheetToggleableColumns = VisaApplicationSheetPresenter::toggleableTableColumns();
            $sheetVisibleColumns = session()->has('visa_application_sheet_column_preferences')
                ? VisaApplicationSheetPresenter::normalizeVisibleTableColumns(
                    (array) session('visa_application_sheet_column_preferences', [])
                )
                : array_keys($sheetToggleableColumns);
            $sheetOfficers = Staff::query()
                ->where('status', 1)
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get(['id', 'first_name', 'last_name']);

            return view('crm.clients.sheets.visa-application-sheet', compact(
                'rows',
                'tab',
                'perPage',
                'activeFilterCount',
                'branches',
                'assignees',
                'currentStages',
                'matterTypes',
                'config',
                'tabConfig',
                'visaType',
                'setupRequired',
                'showSponsorColumns',
                'showRelatedEmployerColumns',
                'showRefusedVisaType',
                'showNeedToUpdateColumn',
                'needToUpdateOptions',
                'refusedVisaTypeFromMatter',
                'refusedVisaTypeOptions',
                'refusedVisaTypeGroups',
                'refusedVisaTypeLabel',
                'refusedVisaTypeSuggestRules',
                'refusedVisaTypeSheetEditable',
                'personResponsibleStaff',
                'personAssistingStaff',
                'handlingOffices',
                'visaSubclasses',
                'nominatingStates',
                'sheetChips',
                'sheetChipCounts',
                'sheetChipWasDefaulted',
                'sheetSortOptions',
                'sheetToggleableColumns',
                'sheetVisibleColumns',
                'sheetOfficers'
            ));
        }

        return view('crm.clients.sheets.visa-type-sheet', compact(
            'rows',
            'tab',
            'perPage',
            'activeFilterCount',
            'branches',
            'assignees',
            'currentStages',
            'matterTypes',
            'config',
            'tabConfig',
            'visaType',
            'setupRequired',
            'showSponsorColumns',
            'showRelatedEmployerColumns',
            'showRefusedVisaType',
            'showNeedToUpdateColumn',
            'needToUpdateOptions',
            'refusedVisaTypeFromMatter',
            'refusedVisaTypeOptions',
            'refusedVisaTypeGroups',
            'refusedVisaTypeLabel',
            'refusedVisaTypeSuggestRules',
            'refusedVisaTypeSheetEditable'
        ));
    }

    protected function getVisaTypeConfig(string $visaType): ?array
    {
        $configs = config('sheets.visa_types', []);

        return $configs[$visaType] ?? null;
    }

    protected function hasRefusedVisaTypeFeature(array $config): bool
    {
        return ! empty($config['has_refused_visa_type'])
            && ($config['reference_table'] ?? '') === 'client_matter_references'
            && Schema::hasColumn('client_matter_references', 'refused_visa_type');
    }

    protected function hasNeedToUpdateFeature(array $config): bool
    {
        return ! empty($config['has_need_to_update'])
            && ($config['reference_table'] ?? '') === 'client_matter_references'
            && Schema::hasColumn('client_matter_references', 'need_to_update');
    }

    protected function usesArtAppealSubject(array $config): bool
    {
        return ($config['reference_type'] ?? '') === ArtAppealSubject::REFERENCE_TYPE;
    }

    /**
     * @return array<string, string>
     */
    protected function getRefusedVisaTypeOptions(array $config): array
    {
        if ($this->usesArtAppealSubject($config)) {
            return ArtAppealSubject::sheetOptions();
        }

        $options = $config['refused_visa_type_options'] ?? [];

        return is_array($options) ? $options : [];
    }

    /**
     * @return array<string, array<string, string>>
     */
    protected function getRefusedVisaTypeGroups(array $config): array
    {
        if ($this->usesArtAppealSubject($config)) {
            return ArtAppealSubject::sheetGroups();
        }

        $groups = $config['refused_visa_type_groups'] ?? [];

        return is_array($groups) ? $groups : [];
    }

    protected function getRefusedVisaTypeLabel(array $config): string
    {
        $label = trim((string) ($config['refused_visa_type_label'] ?? 'Category'));

        return $label !== '' ? $label : 'Category';
    }

    /**
     * @return array<string, list<string>> option key => title needles (lowercase match)
     */
    protected function getRefusedVisaTypeSuggestRules(array $config): array
    {
        $rules = $config['refused_visa_type_suggest'] ?? [];

        return is_array($rules) ? $rules : [];
    }

    /**
     * @return list<string>
     */
    protected function allowedRefusedVisaTypeKeys(array $config): array
    {
        return array_keys($this->getRefusedVisaTypeOptions($config));
    }

    protected function isSetupRequired(array $config): bool
    {
        $refTable = $config['reference_table'] ?? '';
        $remindersTable = $config['reminders_table'] ?? '';
        $checklistCol = $config['checklist_status_column'] ?? '';

        return ! Schema::hasTable($refTable)
            || ! Schema::hasColumn('client_matters', $checklistCol)
            || ! Schema::hasTable($remindersTable);
    }

    protected function getTabConfig(string $visaType, string $tab): array
    {
        $config = $this->getVisaTypeConfig($visaType);
        $prefix = $config['session_prefix'] ?? $visaType.'_sheet_';

        $titles = [
            'ongoing' => 'Ongoing',
            'lodged' => 'Lodged',
            'checklist' => 'Checklist',
            'discontinue' => 'Discontinue',
        ];

        return [
            'title' => $titles[$tab] ?? 'Ongoing',
            'session_key' => $prefix.$tab.'_filters',
        ];
    }

    protected function getFiltersFromSession(Request $request, string $sessionKey): array
    {
        $filterParams = ['branch', 'assignee', 'current_stage', 'visa_expiry_from', 'visa_expiry_to', 'deadline_from', 'deadline_to', 'matter_type', 'refused_visa_type', 'search', 'per_page', 'handling_office', 'migration_agent', 'person_responsible', 'person_assisting', 'visa_subclass', 'nominating_state', 'chip', 'sort_by'];
        foreach ($filterParams as $key) {
            $val = $request->input($key);
            if ($request->has($key) && $val !== null && $val !== '' && (! is_array($val) || ! empty($val))) {
                return [];
            }
        }

        return session($sessionKey, []);
    }

    protected function persistFiltersToSession(Request $request, string $sessionKey): void
    {
        $payload = array_filter([
            'branch' => $request->input('branch'),
            'assignee' => $request->input('assignee'),
            'current_stage' => $request->input('current_stage'),
            'visa_expiry_from' => $request->input('visa_expiry_from'),
            'visa_expiry_to' => $request->input('visa_expiry_to'),
            'deadline_from' => $request->input('deadline_from'),
            'deadline_to' => $request->input('deadline_to'),
            'matter_type' => $request->input('matter_type'),
            'refused_visa_type' => $request->input('refused_visa_type'),
            'search' => $request->input('search'),
            'per_page' => $request->input('per_page'),
            'handling_office' => $request->input('handling_office'),
            'migration_agent' => $request->input('migration_agent'),
            'person_responsible' => $request->input('person_responsible'),
            'person_assisting' => $request->input('person_assisting'),
            'visa_subclass' => $request->input('visa_subclass'),
            'nominating_state' => $request->input('nominating_state'),
            'chip' => $request->input('chip'),
            'sort_by' => $request->input('sort_by'),
        ], function ($v) {
            if (is_array($v)) {
                return ! empty($v);
            }

            return $v !== null && $v !== '';
        });
        session()->put($sessionKey, $payload);
    }

    protected function getAssignees()
    {
        $allIds = DB::table('client_matters')
            ->select('sel_migration_agent')
            ->whereNotNull('sel_migration_agent')
            ->distinct()
            ->pluck('sel_migration_agent')
            ->merge(
                DB::table('client_matters')->select('sel_person_responsible')->whereNotNull('sel_person_responsible')->distinct()->pluck('sel_person_responsible')
            )
            ->merge(
                DB::table('client_matters')->select('sel_person_assisting')->whereNotNull('sel_person_assisting')->distinct()->pluck('sel_person_assisting')
            )
            ->unique()
            ->filter()
            ->values();
        $assignees = Staff::where('status', 1)
            ->whereIn('id', $allIds)
            ->orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name']);
        $currentUser = Auth::user();
        if ($currentUser && $assignees->pluck('id')->doesntContain($currentUser->id)) {
            $assignees->push($currentUser);
            $assignees = $assignees->sortBy(fn ($a) => trim(($a->first_name ?? '').' '.($a->last_name ?? '')))->values();
        }

        return $assignees;
    }

    protected function getCurrentStagesForTab(string $tab, array $config)
    {
        $key = match ($tab) {
            'lodged' => 'lodged_stages',
            'discontinue' => 'discontinue_stages',
            'checklist' => 'checklist_early_stages',
            default => 'ongoing_stages',
        };
        $stages = $config[$key] ?? [];
        if (! is_array($stages)) {
            $stages = [];
        }

        return collect($stages)->filter(fn ($s) => $s !== null && trim((string) $s) !== '')
            ->values()->mapWithKeys(fn ($s) => [trim((string) $s) => trim((string) $s)]);
    }

    /**
     * Get distinct matter types (titles) for the visa type, for filter dropdown.
     */
    protected function getMatterTypesForVisaType(array $config): array
    {
        $matterCondition = $this->getMatterCondition($config);
        $titles = DB::table('matters as m')
            ->whereRaw($matterCondition)
            ->whereNotNull('m.title')
            ->where('m.title', '!=', '')
            ->distinct()
            ->orderBy('m.title')
            ->pluck('m.title')
            ->map(fn ($t) => trim((string) $t))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return array_combine($titles, $titles) ?: [];
    }

    /**
     * Build Checklist tab results including both client matters and leads.
     */
    protected function buildChecklistTabWithLeads(Request $request, array $config, int $perPage, string $visaType = ''): LengthAwarePaginator
    {
        $refTable = $config['reference_table'];
        $refAlias = $config['reference_alias'];
        $refType = $config['reference_type'] ?? $visaType;
        $checklistCol = $config['checklist_status_column'];
        $leadRefTable = $config['lead_reference_table'] ?? null;
        $remindersTable = $config['reminders_table'] ?? null;
        $leadRemindersTable = $config['lead_reminders_table'] ?? null;
        $matterCondition = $this->getMatterCondition($config);

        // PostgreSQL lowercases unquoted identifiers; TotalBLOCKFEE must stay quoted.
        $cafTotalBlockFee = 'caf."TotalBLOCKFEE"';

        $checklistBlockFeeSelect = Schema::hasTable('cost_assignment_forms')
            ? "(SELECT {$cafTotalBlockFee} FROM cost_assignment_forms AS caf WHERE caf.client_matter_id = cm.id ORDER BY caf.created_at DESC, caf.id DESC LIMIT 1) AS checklist_block_fee"
            : 'NULL AS checklist_block_fee';

        // Client matters (clients + leads): workflow Checklist and/or at least one cp_doc_checklists row for this matter.
        $clientQuery = DB::table('client_matters as cm')
            ->join('matters as m', 'm.id', '=', 'cm.sel_matter_id')
            ->leftJoin("{$refTable} as {$refAlias}", function ($j) use ($refAlias, $refType, $refTable) {
                $j->on("{$refAlias}.client_id", '=', 'cm.client_id')
                    ->on("{$refAlias}.client_matter_id", '=', 'cm.id');
                if (! empty($refType) && $refTable === 'client_matter_references') {
                    $j->where("{$refAlias}.type", '=', $refType);
                }
            })
            ->leftJoin('workflow_stages as ws', 'cm.workflow_stage_id', '=', 'ws.id')
            ->join('admins', 'cm.client_id', '=', 'admins.id')
            ->leftJoin('staff as agent', 'cm.sel_migration_agent', '=', 'agent.id')
            ->leftJoin('branches', 'cm.office_id', '=', 'branches.id')
            ->whereRaw($matterCondition)
            ->whereRaw('cm.matter_status = 1')
            ->where(function ($q) use ($config) {
                $checklistStages = array_map('strtolower', $config['checklist_early_stages'] ?? ['Checklist']);
                if (! empty($checklistStages)) {
                    $ph = implode(',', array_fill(0, count($checklistStages), '?'));
                    $q->whereRaw('LOWER(TRIM(COALESCE(ws.name, \'\'))) IN ('.$ph.')', $checklistStages);
                } else {
                    $q->whereRaw("LOWER(TRIM(COALESCE(ws.name, ''))) = 'checklist'");
                }

                // Default true so other sheets keep matters that still have portal doc checklists.
                // Employer Sponsored sets checklist_match_doc_checklists => false (stage Checklist only).
                $includeDocChecklists = $config['checklist_match_doc_checklists'] ?? true;
                if ($includeDocChecklists && Schema::hasTable('cp_doc_checklists')) {
                    $q->orWhereExists(function ($sub) {
                        $sub->select(DB::raw('1'))
                            ->from('cp_doc_checklists as cpdc')
                            ->whereColumn('cpdc.client_matter_id', 'cm.id');
                    });
                }
            })
            ->where(function ($q) use ($checklistCol) {
                $q->whereNull("cm.{$checklistCol}")
                    ->orWhereIn("cm.{$checklistCol}", ['active', 'hold']);
            })
            ->where('admins.is_archived', 0)
            ->whereIn('admins.type', ['client', 'lead'])
            ->whereNull('admins.is_deleted');

        StaffClientVisibility::applyExcludeSuperAdminOnlyLockedClientsOnAdminJoin($clientQuery, 'admins');

        $clientQuery->select(
            'cm.id as matter_internal_id',
            'cm.client_id',
            'cm.sel_matter_id',
            'admins.type as admin_entity_type',
            'admins.client_id as crm_ref',
            'admins.first_name',
            'admins.last_name',
            'admins.dob',
            DB::raw('('.CurrentVisaExpiry::sql('admins').') as visa_expiry'),
            'cm.client_unique_matter_no',
            'm.title as matter_title',
            'cm.deadline',
            'cm.other_reference',
            'cm.department_reference',
            'cm.office_id',
            'cm.matter_status',
            'cm.sel_migration_agent as assignee_id',
            'cm.sel_person_responsible',
            'cm.sel_person_assisting',
            Schema::hasColumn('client_matters', 'visa_workflow_data')
                ? 'cm.visa_workflow_data'
                : DB::raw('NULL as visa_workflow_data'),
            Schema::hasColumn('client_matters', 'lodgement_date')
                ? 'cm.lodgement_date'
                : DB::raw('NULL as lodgement_date'),
            'admins.followup_date',
            DB::raw("CONCAT(COALESCE(agent.first_name, ''), ' ', COALESCE(agent.last_name, '')) as assignee_name"),
            'branches.office_name as branch_name',
            'ws.name as application_stage',
            "{$refAlias}.current_status",
            "{$refAlias}.payment_display_note",
            "{$refAlias}.comments as sheet_comment_text",
            $this->needToUpdateSelectColumn($refAlias),
            "{$refAlias}.checklist_sent_at",
            "{$refAlias}.is_pinned",
            $this->verifiedByNameSelect($refAlias),
            $this->refusedVisaTypeSelectColumn($config, $refAlias, 'm.title', 'm.nick_name'),
            DB::raw("COALESCE(cm.{$checklistCol}, 'active') as tr_checklist_status"),
            DB::raw($checklistBlockFeeSelect),
            DB::raw('cm.created_at as sheet_row_created_at'),
            DB::raw('NULL as lead_ref_row_id'),
            DB::raw('0 as is_lead'),
            'm.nick_name as matter_nick'
        );
        if ($this->isSponsorSheet($config)) {
            $clientQuery->addSelect($this->sponsorSheetSelects('cm.client_id', 'cm.id'));
        }
        $this->applyFilters($clientQuery, $request, $config, 'cm');
        $clientRows = $clientQuery->get();

        $leadRows = collect();
        $streamFromMatter = VisaSheetCategory::derivesFromMatter($config);
        $skipLeadsForRefusedFilter = $this->hasRefusedVisaTypeFeature($config)
            && ! $streamFromMatter
            && $request->filled('refused_visa_type');
        if ($leadRefTable && Schema::hasTable($leadRefTable) && ! $skipLeadsForRefusedFilter) {
            $matterIds = DB::table(DB::raw('matters as m'))->whereRaw($matterCondition)->pluck('id');
            if ($matterIds->isNotEmpty()) {
                $leadBlockFeeSql = Schema::hasTable('cost_assignment_forms')
                    ? "(SELECT {$cafTotalBlockFee} FROM cost_assignment_forms AS caf INNER JOIN client_matters AS lcm ON caf.client_matter_id = lcm.id WHERE lcm.client_id = a.id AND lcm.sel_matter_id = lr.matter_id ORDER BY caf.created_at DESC, caf.id DESC LIMIT 1) AS checklist_block_fee"
                    : 'NULL AS checklist_block_fee';
                $leadQuery = DB::table($leadRefTable.' as lr')
                    ->where('lr.type', $refType)
                    ->join('admins as a', 'lr.lead_id', '=', 'a.id')
                    ->join('matters as m', 'lr.matter_id', '=', 'm.id')
                    ->whereIn('lr.matter_id', $matterIds)
                    ->where('a.is_archived', 0)
                    ->where('a.type', 'lead')
                    ->whereNull('a.is_deleted');
                StaffClientVisibility::applyExcludeSuperAdminOnlyLockedClientsOnAdminJoin($leadQuery, 'a');
                $leadQuery->select(
                    DB::raw('NULL as matter_internal_id'),
                    'lr.lead_id as client_id',
                    'a.client_id as crm_ref',
                    'a.first_name',
                    'a.last_name',
                    'a.dob',
                    DB::raw('('.CurrentVisaExpiry::sql('a').') as visa_expiry'),
                    DB::raw("CONCAT('Lead - ', COALESCE(m.title, '')) as client_unique_matter_no"),
                    'm.title as matter_title',
                    'lr.matter_id as sel_matter_id',
                    DB::raw('NULL as deadline'),
                    DB::raw('NULL as other_reference'),
                    DB::raw('NULL as department_reference'),
                    DB::raw('NULL as office_id'),
                    DB::raw('NULL as assignee_id'),
                    DB::raw('NULL as sel_person_responsible'),
                    DB::raw('NULL as sel_person_assisting'),
                    DB::raw('NULL as visa_workflow_data'),
                    DB::raw('NULL as lodgement_date'),
                    DB::raw('NULL as followup_date'),
                    DB::raw("'' as assignee_name"),
                    DB::raw('NULL as branch_name'),
                    DB::raw("'Lead' as application_stage"),
                    DB::raw('NULL as current_status'),
                    DB::raw('NULL as payment_display_note'),
                    DB::raw('NULL as sheet_comment_text'),
                    DB::raw('NULL as need_to_update'),
                    'lr.checklist_sent_at',
                    DB::raw('false as is_pinned'),
                    DB::raw('NULL as verified_by_name'),
                    $streamFromMatter
                        ? $this->refusedVisaTypeSelectColumn($config, 'lr', 'm.title', 'm.nick_name')
                        : DB::raw('NULL as refused_visa_type'),
                    DB::raw("'active' as tr_checklist_status"),
                    DB::raw($leadBlockFeeSql),
                    'lr.created_at as sheet_row_created_at',
                    'lr.id as lead_ref_row_id',
                    DB::raw('1 as is_lead'),
                    'm.nick_name as matter_nick'
                );
                if ($this->isSponsorSheet($config)) {
                    $leadQuery->addSelect($this->sponsorSheetSelects('lr.lead_id', 'NULL'));
                }

                if ($request->filled('search')) {
                    $search = '%'.strtolower($request->input('search')).'%';
                    $leadQuery->where(function ($q) use ($search, $config) {
                        $q->whereRaw('LOWER(a.first_name) LIKE ?', [$search])
                            ->orWhereRaw('LOWER(a.last_name) LIKE ?', [$search])
                            ->orWhereRaw('LOWER(a.client_id) LIKE ?', [$search]);
                        if ($this->isSponsorSheet($config) && Schema::hasTable('companies')) {
                            $q->orWhereRaw(
                                "EXISTS (SELECT 1 FROM companies c WHERE c.admin_id = a.id AND (LOWER(c.company_name) LIKE ? OR LOWER(COALESCE(c.trading_name, '')) LIKE ?))",
                                [$search, $search]
                            );
                        }
                    });
                }
                if ($request->filled('matter_type')) {
                    $val = $request->input('matter_type');
                    $leadQuery->whereRaw('LOWER(m.title) LIKE ?', ['%'.strtolower($val).'%']);
                }
                if ($streamFromMatter && $request->filled('refused_visa_type')) {
                    $refusedType = (string) $request->input('refused_visa_type');
                    if (in_array($refusedType, $this->allowedRefusedVisaTypeKeys($config), true)) {
                        $leadQuery->whereRaw(
                            VisaSheetCategory::sqlCase('m.title', 'm.nick_name', $this->getRefusedVisaTypeSuggestRules($config)).' = ?',
                            [$refusedType]
                        );
                    }
                }
                $leadRows = $leadQuery->get();
            }
        }

        if ($visaType === 'pr' && $this->visaApplicationSheetHasExclusiveFilters($request)) {
            $leadRows = collect();
        }

        // Prefer the client_matters row when both exist (sent checklist created lead_matter_references + same matter).
        $clientLeadMatterKeys = [];
        foreach ($clientRows as $r) {
            if (isset($r->sel_matter_id)) {
                $clientLeadMatterKeys[(int) $r->client_id.':'.(int) $r->sel_matter_id] = true;
            }
        }
        $leadRows = $leadRows->filter(function ($r) use ($clientLeadMatterKeys) {
            $mid = isset($r->sel_matter_id) ? (int) $r->sel_matter_id : 0;
            if ($mid <= 0) {
                return true;
            }

            return ! isset($clientLeadMatterKeys[(int) $r->client_id.':'.$mid]);
        })->values();

        foreach ($clientRows as $r) {
            $r->is_lead = (($r->admin_entity_type ?? '') === 'lead') ? 1 : 0;
            unset($r->admin_entity_type);
        }
        foreach ($leadRows as $r) {
            $r->is_lead = 1;
        }

        $all = $clientRows->concat($leadRows);
        $sheetRowTimestamp = static function ($row): int {
            $raw = $row->sheet_row_created_at ?? null;
            if ($raw === null || $raw === '') {
                return 0;
            }
            try {
                return Carbon::parse($raw)->timestamp;
            } catch (\Exception $e) {
                return 0;
            }
        };
        $checklistSortTieBreaker = static function ($row): int {
            return ! empty($row->is_lead)
                ? (int) ($row->lead_ref_row_id ?? 0)
                : (int) ($row->matter_internal_id ?? 0);
        };
        if ($request->filled('sort')) {
            $all = $this->sortChecklistCollection($all, $request, $config);
        } elseif ($visaType === 'pr' && $request->filled('sort_by')) {
            $all = $this->sortVisaApplicationChecklistCollection($all, (string) $request->input('sort_by'));
        } else {
            // Newest-created first globally (matter created_at vs lead reference created_at).
            $all = $all->sort(function ($a, $b) use ($sheetRowTimestamp, $checklistSortTieBreaker, $config) {
                $aUrgent = $this->visaExpiryIsWithinDays($this->checklistUrgencyDate($a, $config), 3) ? 0 : 1;
                $bUrgent = $this->visaExpiryIsWithinDays($this->checklistUrgencyDate($b, $config), 3) ? 0 : 1;
                if ($aUrgent !== $bUrgent) {
                    return $aUrgent <=> $bUrgent;
                }
                if ($aUrgent === 0) {
                    return strcmp((string) $this->checklistUrgencyDate($a, $config), (string) $this->checklistUrgencyDate($b, $config));
                }

                $aPin = ! empty($a->is_pinned) ? 1 : 0;
                $bPin = ! empty($b->is_pinned) ? 1 : 0;
                if ($bPin !== $aPin) {
                    return $bPin <=> $aPin;
                }

                $ta = $sheetRowTimestamp($a);
                $tb = $sheetRowTimestamp($b);
                if ($tb !== $ta) {
                    return $tb <=> $ta;
                }

                return $checklistSortTieBreaker($b) <=> $checklistSortTieBreaker($a);
            })->values();
        }
        if ($remindersTable && Schema::hasTable($remindersTable)) {
            foreach ($all as $row) {
                if ($row->is_lead) {
                    if ($leadRemindersTable && Schema::hasTable($leadRemindersTable)) {
                        $row->email_reminder_latest = DB::table($leadRemindersTable)->where('visa_type', $refType)->where('lead_id', $row->client_id)->where('type', 'email')->max('reminded_at');
                        $row->email_reminder_count = DB::table($leadRemindersTable)->where('visa_type', $refType)->where('lead_id', $row->client_id)->where('type', 'email')->count();
                        $row->sms_reminder_latest = DB::table($leadRemindersTable)->where('visa_type', $refType)->where('lead_id', $row->client_id)->where('type', 'sms')->max('reminded_at');
                        $row->sms_reminder_count = DB::table($leadRemindersTable)->where('visa_type', $refType)->where('lead_id', $row->client_id)->where('type', 'sms')->count();
                        $row->phone_reminder_latest = DB::table($leadRemindersTable)->where('visa_type', $refType)->where('lead_id', $row->client_id)->where('type', 'phone')->max('reminded_at');
                        $row->phone_reminder_count = DB::table($leadRemindersTable)->where('visa_type', $refType)->where('lead_id', $row->client_id)->where('type', 'phone')->count();
                    } else {
                        $row->email_reminder_latest = $row->email_reminder_count = $row->sms_reminder_latest = $row->sms_reminder_count = $row->phone_reminder_latest = $row->phone_reminder_count = null;
                    }
                } else {
                    $row->email_reminder_latest = DB::table($remindersTable)->where('visa_type', $refType)->where('client_matter_id', $row->matter_internal_id)->where('type', 'email')->max('reminded_at');
                    $row->email_reminder_count = DB::table($remindersTable)->where('visa_type', $refType)->where('client_matter_id', $row->matter_internal_id)->where('type', 'email')->count();
                    $row->sms_reminder_latest = DB::table($remindersTable)->where('visa_type', $refType)->where('client_matter_id', $row->matter_internal_id)->where('type', 'sms')->max('reminded_at');
                    $row->sms_reminder_count = DB::table($remindersTable)->where('visa_type', $refType)->where('client_matter_id', $row->matter_internal_id)->where('type', 'sms')->count();
                    $row->phone_reminder_latest = DB::table($remindersTable)->where('visa_type', $refType)->where('client_matter_id', $row->matter_internal_id)->where('type', 'phone')->max('reminded_at');
                    $row->phone_reminder_count = DB::table($remindersTable)->where('visa_type', $refType)->where('client_matter_id', $row->matter_internal_id)->where('type', 'phone')->count();
                }
            }
        }
        $this->attachClientEmails($all);

        $total = $all->count();
        $page = (int) $request->get('page', 1);
        $slice = $all->slice(($page - 1) * $perPage, $perPage)->values();
        $visaTypeParam = $request->route('visaType');
        $path = route('clients.sheets.visa-type', ['visaType' => $visaTypeParam]);

        return new LengthAwarePaginator($slice, $total, $perPage, $page, ['path' => $path, 'pageName' => 'page']);
    }

    protected function getMatterCondition(array $config): string
    {
        $nickNames = $config['matter_nick_names'] ?? [];
        $patterns = $config['matter_title_patterns'] ?? [];
        $cond = [];
        foreach ($nickNames as $n) {
            $cond[] = "LOWER(COALESCE(m.nick_name, '')) = '".addslashes(strtolower($n))."'";
        }
        foreach ($patterns as $p) {
            $cond[] = "LOWER(COALESCE(m.title, '')) LIKE '%".addslashes(strtolower($p))."%'";
        }

        return $cond ? '('.implode(' OR ', $cond).')' : '1 = 0';
    }

    protected function buildBaseQuery(Request $request, string $tab, array $config)
    {
        $matterCondition = $this->getMatterCondition($config);
        $refTable = $config['reference_table'];
        $refAlias = $config['reference_alias'];
        $visaType = $request->route('visaType', '');
        $refType = $config['reference_type'] ?? $visaType;
        $checklistCol = $config['checklist_status_column'];
        $lodgementDateSql = Schema::hasColumn('client_matters', 'lodgement_date')
            ? 'cm.lodgement_date,'
            : 'NULL as lodgement_date,';

        // One row per matter (per plan: "one row per TR matter — filtered by active tab").
        // Show ALL matters matching the visa type and tab, not just latest per client.
        $baseMattersSql = '
            SELECT
                cm.id AS matter_id,
                cm.client_id,
                cm.client_unique_matter_no,
                cm.other_reference,
                cm.department_reference,
                cm.sel_migration_agent,
                cm.sel_person_responsible,
                cm.sel_person_assisting,
                cm.office_id,
                cm.workflow_stage_id,
                cm.decision_outcome,
                cm.decision_note,
                cm.matter_status,
                cm.deadline,
                '.(Schema::hasColumn('client_matters', 'visa_workflow_data') ? 'cm.visa_workflow_data,' : 'NULL as visa_workflow_data,')."
                cm.sel_matter_id,
                {$lodgementDateSql}
                cm.{$checklistCol} as checklist_status,
                m.title as matter_title,
                m.nick_name as matter_nick
            FROM client_matters cm
            INNER JOIN matters m ON m.id = cm.sel_matter_id
            WHERE {$matterCondition}
        ";

        $query = DB::table(DB::raw('('.$baseMattersSql.') AS latest_matter'))
            ->leftJoin("{$refTable} as {$refAlias}", function ($join) use ($refAlias, $refType, $refTable) {
                $join->on("{$refAlias}.client_id", '=', 'latest_matter.client_id')
                    ->on("{$refAlias}.client_matter_id", '=', 'latest_matter.matter_id');
                if (! empty($refType) && $refTable === 'client_matter_references') {
                    $join->where("{$refAlias}.type", '=', $refType);
                }
            })
            ->leftJoin('workflow_stages as ws', 'latest_matter.workflow_stage_id', '=', 'ws.id')
            ->join('admins', 'latest_matter.client_id', '=', 'admins.id')
            ->leftJoin('staff as agent', 'latest_matter.sel_migration_agent', '=', 'agent.id')
            ->leftJoin('branches', 'latest_matter.office_id', '=', 'branches.id')
            ->select(
                'latest_matter.matter_id as matter_internal_id',
                'latest_matter.client_id',
                'admins.client_id as crm_ref',
                'admins.first_name',
                'admins.last_name',
                'admins.dob',
                DB::raw('('.CurrentVisaExpiry::sql('admins').') as visa_expiry'),
                'latest_matter.client_unique_matter_no',
                'latest_matter.matter_title',
                'latest_matter.matter_nick',
                'latest_matter.deadline',
                'latest_matter.lodgement_date',
                'latest_matter.matter_status',
                'latest_matter.other_reference',
                'latest_matter.department_reference',
                'latest_matter.office_id',
                'latest_matter.sel_migration_agent as assignee_id',
                'latest_matter.sel_person_responsible',
                'latest_matter.sel_person_assisting',
                'latest_matter.visa_workflow_data',
                'latest_matter.sel_matter_id',
                'admins.followup_date',
                DB::raw("CONCAT(COALESCE(agent.first_name, ''), ' ', COALESCE(agent.last_name, '')) as assignee_name"),
                'branches.office_name as branch_name',
                'ws.name as application_stage',
                "{$refAlias}.current_status",
                "{$refAlias}.payment_display_note",
                "{$refAlias}.institute_override",
                "{$refAlias}.comments as sheet_comment_text",
                $this->needToUpdateSelectColumn($refAlias),
                "{$refAlias}.checklist_sent_at",
                "{$refAlias}.is_pinned",
                $this->verifiedByNameSelect($refAlias),
                $this->refusedVisaTypeSelectColumn($config, $refAlias, 'latest_matter.matter_title', 'latest_matter.matter_nick'),
                'latest_matter.checklist_status as tr_checklist_status',
                'latest_matter.decision_outcome',
                'latest_matter.decision_note'
            )
            ->where('admins.is_archived', 0)
            ->whereIn('admins.type', ['client', 'lead'])
            ->whereNull('admins.is_deleted');

        StaffClientVisibility::applyExcludeSuperAdminOnlyLockedClientsOnAdminJoin($query, 'admins');

        if ($this->isSponsorSheet($config)) {
            $query->addSelect($this->sponsorSheetSelects('latest_matter.client_id', 'latest_matter.matter_id'));
        }

        $this->applyTabFilter($query, $tab, $config);

        return $query;
    }

    protected function applyTabFilter(QueryBuilder $query, string $tab, array $config): void
    {
        $ongoingStages = array_map('strtolower', $config['ongoing_stages'] ?? []);
        $lodgedStages = array_map('strtolower', $config['lodged_stages'] ?? []);
        $checklistStages = array_map('strtolower', $config['checklist_early_stages'] ?? []);
        $discontinueStages = array_map('strtolower', $config['discontinue_stages'] ?? []);
        $excludedForOngoing = array_merge($lodgedStages, $checklistStages, $discontinueStages);

        if ($tab === 'discontinue') {
            $query->where(function ($q) use ($discontinueStages) {
                $q->whereRaw('latest_matter.matter_status = 0');
                if (! empty($discontinueStages)) {
                    $ph = implode(',', array_fill(0, count($discontinueStages), '?'));
                    $q->orWhereRaw('LOWER(TRIM(ws.name)) IN ('.$ph.')', $discontinueStages);
                }
            });
        } elseif ($tab === 'lodged') {
            $query->whereRaw('latest_matter.matter_status = 1');
            if (! empty($lodgedStages)) {
                $ph = implode(',', array_fill(0, count($lodgedStages), '?'));
                $query->whereRaw('LOWER(TRIM(ws.name)) IN ('.$ph.')', $lodgedStages);
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif ($tab === 'checklist') {
            $query->whereRaw('latest_matter.matter_status = 1');
            if (! empty($checklistStages)) {
                $ph = implode(',', array_fill(0, count($checklistStages), '?'));
                $query->whereRaw('LOWER(TRIM(ws.name)) IN ('.$ph.')', $checklistStages);
            } else {
                $query->whereRaw('1 = 0');
            }
            $query->where(function ($q) {
                $q->whereNull('latest_matter.checklist_status')
                    ->orWhereIn('latest_matter.checklist_status', ['active', 'hold']);
            });
        } else {
            $query->whereRaw('latest_matter.matter_status = 1');
            if (! empty($excludedForOngoing)) {
                $ph = implode(',', array_fill(0, count($excludedForOngoing), '?'));
                $query->whereRaw('(LOWER(TRIM(ws.name)) NOT IN ('.$ph.') OR ws.name IS NULL)', $excludedForOngoing);
            }
        }
    }

    /**
     * Apply filters to a visa sheet query.
     *
     * @param  string  $matterAlias  Table alias for the matter columns (e.g. 'latest_matter' for buildBaseQuery subquery, 'cm' for buildChecklistTabWithLeads client query)
     */
    protected function applyFilters(QueryBuilder $query, Request $request, array $config, string $matterAlias = 'latest_matter'): QueryBuilder
    {
        $refAlias = $config['reference_alias'] ?? 'ref';

        if ($request->filled('branch')) {
            $branchIds = is_array($request->input('branch')) ? $request->input('branch') : [$request->input('branch')];
            $query->whereIn("{$matterAlias}.office_id", $branchIds);
        }
        if ($request->filled('assignee') && $request->input('assignee') !== 'all') {
            $assigneeId = $request->input('assignee') === 'me' ? Auth::id() : $request->input('assignee');
            if ($assigneeId) {
                $query->where(function ($q) use ($assigneeId, $matterAlias) {
                    $q->where("{$matterAlias}.sel_migration_agent", $assigneeId)
                        ->orWhere("{$matterAlias}.sel_person_responsible", $assigneeId)
                        ->orWhere("{$matterAlias}.sel_person_assisting", $assigneeId);
                });
            }
        }
        if ($request->filled('current_stage')) {
            $query->where('ws.name', $request->input('current_stage'));
        }
        if ($request->filled('visa_expiry_from') || $request->filled('visa_expiry_to')) {
            $sponsorEndSql = null;
            if ($this->isSponsorSheet($config) && $this->sponsorTablesReady()) {
                $sponsorEndSql = $this->sponsorApprovalEndSql(
                    $this->sponsorClientIdColumn($matterAlias),
                    $this->sponsorMatterIdColumn($matterAlias)
                );
            }
            if ($request->filled('visa_expiry_from')) {
                try {
                    $from = Carbon::createFromFormat('d/m/Y', $request->input('visa_expiry_from'))->startOfDay();
                    if ($sponsorEndSql !== null) {
                        $query->whereRaw("({$sponsorEndSql}) >= ?", [$from]);
                    } else {
                        $query->whereRaw('('.CurrentVisaExpiry::sql('admins').') >= ?', [$from]);
                    }
                } catch (\Exception $e) {
                }
            }
            if ($request->filled('visa_expiry_to')) {
                try {
                    $to = Carbon::createFromFormat('d/m/Y', $request->input('visa_expiry_to'))->endOfDay();
                    if ($sponsorEndSql !== null) {
                        $query->whereRaw("({$sponsorEndSql}) <= ?", [$to]);
                    } else {
                        $query->whereRaw('('.CurrentVisaExpiry::sql('admins').') <= ?', [$to]);
                    }
                } catch (\Exception $e) {
                }
            }
        }
        if ($request->filled('deadline_from')) {
            try {
                $from = Carbon::createFromFormat('d/m/Y', $request->input('deadline_from'))->startOfDay();
                $query->whereRaw("{$matterAlias}.deadline >= ?", [$from]);
            } catch (\Exception $e) {
            }
        }
        if ($request->filled('deadline_to')) {
            try {
                $to = Carbon::createFromFormat('d/m/Y', $request->input('deadline_to'))->endOfDay();
                $query->whereRaw("{$matterAlias}.deadline <= ?", [$to]);
            } catch (\Exception $e) {
            }
        }
        if ($request->filled('matter_type')) {
            $val = $request->input('matter_type');
            $matterTitleCol = $matterAlias === 'latest_matter' ? 'latest_matter.matter_title' : 'm.title';
            $query->whereRaw("LOWER({$matterTitleCol}) LIKE ?", ['%'.strtolower($val).'%']);
        }
        if ($this->hasRefusedVisaTypeFeature($config) && $request->filled('refused_visa_type')) {
            $refusedType = (string) $request->input('refused_visa_type');
            if (in_array($refusedType, $this->allowedRefusedVisaTypeKeys($config), true)) {
                if (VisaSheetCategory::derivesFromMatter($config)) {
                    $titleExpr = $matterAlias === 'latest_matter' ? 'latest_matter.matter_title' : 'm.title';
                    $nickExpr = $matterAlias === 'latest_matter' ? 'latest_matter.matter_nick' : 'm.nick_name';
                    $query->whereRaw(
                        VisaSheetCategory::sqlCase($titleExpr, $nickExpr, $this->getRefusedVisaTypeSuggestRules($config)).' = ?',
                        [$refusedType]
                    );
                } else {
                    $query->where("{$refAlias}.refused_visa_type", $refusedType);
                }
            }
        }
        $isPrVisaSheet = ($request->route('visaType') ?? '') === 'pr';
        if ($isPrVisaSheet) {
            $query = $this->applyVisaApplicationSheetFilters($query, $request, $matterAlias);
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower($request->input('search')).'%';
            $query->where(function ($q) use ($search, $refAlias, $matterAlias, $config, $isPrVisaSheet) {
                $q->whereRaw('LOWER(admins.first_name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(admins.last_name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(admins.client_id) LIKE ?', [$search])
                    ->orWhereRaw("LOWER({$refAlias}.current_status) LIKE ?", [$search])
                    ->orWhereRaw('LOWER(ws.name) LIKE ?', [$search])
                    ->orWhereRaw("LOWER({$matterAlias}.other_reference) LIKE ?", [$search])
                    ->orWhereRaw("LOWER({$matterAlias}.department_reference) LIKE ?", [$search])
                    ->orWhereRaw("LOWER({$matterAlias}.client_unique_matter_no) LIKE ?", [$search]);
                if ($isPrVisaSheet && Schema::hasColumn('client_matters', 'visa_workflow_data')) {
                    $q->orWhereRaw("LOWER(COALESCE({$matterAlias}.visa_workflow_data->>'trn', '')) LIKE ?", [$search])
                        ->orWhereRaw("LOWER(COALESCE({$matterAlias}.visa_workflow_data->>'nomRef', '')) LIKE ?", [$search])
                        ->orWhereRaw("LOWER(COALESCE({$matterAlias}.visa_workflow_data->>'nextAction', '')) LIKE ?", [$search]);
                }
                if ($this->isSponsorSheet($config) && Schema::hasTable('companies')) {
                    $clientCol = $this->sponsorClientIdColumn($matterAlias);
                    $q->orWhereRaw(
                        "EXISTS (SELECT 1 FROM companies c WHERE c.admin_id = {$clientCol} AND (LOWER(c.company_name) LIKE ? OR LOWER(COALESCE(c.trading_name, '')) LIKE ?))",
                        [$search, $search]
                    );
                }
            });
        }

        return $query;
    }

    protected function applySorting(QueryBuilder $query, Request $request, string $tab, array $config): QueryBuilder
    {
        $refAlias = $config['reference_alias'] ?? 'ref';

        // Approvals or visas expiring within 3 days stay above verified rows.
        $today = Carbon::today()->toDateString();
        $withinThreeDays = Carbon::today()->addDays(3)->toDateString();
        $sponsorSort = $this->isSponsorSheet($config) && $this->sponsorTablesReady();
        $approvalEndSql = $sponsorSort
            ? '('.$this->sponsorApprovalEndSql('latest_matter.client_id', 'latest_matter.matter_id').')'
            : null;
        $visaExpirySql = '('.CurrentVisaExpiry::sql('admins').')';
        $expiresWithinThreeDays = $sponsorSort
            ? "{$approvalEndSql} IS NOT NULL AND {$approvalEndSql} BETWEEN ? AND ?"
            : "{$visaExpirySql} IS NOT NULL AND {$visaExpirySql}::text <> '0000-00-00' AND {$visaExpirySql} BETWEEN ? AND ?";
        $query->orderByRaw("CASE WHEN {$expiresWithinThreeDays} THEN 0 ELSE 1 END ASC", [$today, $withinThreeDays]);
        if ($sponsorSort) {
            $query->orderByRaw("CASE WHEN {$expiresWithinThreeDays} THEN {$approvalEndSql} END ASC NULLS LAST", [$today, $withinThreeDays]);
        } else {
            $query->orderByRaw("CASE WHEN {$expiresWithinThreeDays} THEN {$visaExpirySql} END ASC NULLS LAST", [$today, $withinThreeDays]);
        }

        // Verified rows (starred by the backend team) come next, still below the 3-day expiry files.
        $query->orderByRaw("CASE WHEN {$refAlias}.is_pinned = true THEN 1 ELSE 0 END DESC");

        // Second priority: checklist hold status (only for checklist tab)
        if ($tab === 'checklist') {
            $query->orderByRaw("CASE WHEN COALESCE(latest_matter.checklist_status, 'active') = 'hold' THEN 1 ELSE 0 END ASC");
        }

        $sortField = $request->get('sort');
        $sortDirection = strtolower($request->get('direction', 'asc'));
        if (! in_array($sortDirection, ['asc', 'desc'], true)) {
            $sortDirection = 'asc';
        }

        if (($request->route('visaType') ?? '') === 'pr' && $request->filled('sort_by') && ! $sortField) {
            $this->applyVisaApplicationSheetSort($query, (string) $request->input('sort_by'));
        } elseif ($sortField) {
            $this->applyExplicitSort($query, $sortField, $sortDirection, $config);
        } elseif ($sponsorSort) {
            $query->orderByRaw('latest_matter.deadline ASC NULLS LAST');
            $query->orderByRaw("{$approvalEndSql} ASC NULLS LAST");
        } else {
            // Default: nearest deadline, then visa expiry
            $query->orderByRaw('latest_matter.deadline ASC NULLS LAST');

            $visaExpirySql = '('.CurrentVisaExpiry::sql('admins').')';
            $query->orderByRaw("CASE WHEN {$visaExpirySql} IS NULL OR {$visaExpirySql}::text = '0000-00-00' THEN 1 ELSE 0 END ASC");
            $query->orderByRaw("{$visaExpirySql} ASC");
        }

        $query->orderBy('latest_matter.matter_id', 'asc');

        return $query;
    }

    protected function applyExplicitSort(QueryBuilder $query, string $sortField, string $sortDirection, array $config = []): void
    {
        $nullsLast = $sortDirection === 'asc' ? 'LAST' : 'FIRST';
        $sponsorSort = $this->isSponsorSheet($config) && $this->sponsorTablesReady();

        switch ($sortField) {
            case 'crm_ref':
                $query->orderBy('admins.client_id', $sortDirection);
                break;
            case 'name':
                $query->orderBy('admins.last_name', $sortDirection);
                $query->orderBy('admins.first_name', $sortDirection);
                break;
            case 'dob':
                $query->orderByRaw('admins.dob '.$sortDirection.' NULLS '.$nullsLast);
                break;
            case 'stage':
                $query->orderBy('ws.name', $sortDirection);
                break;
            case 'assignee':
                $query->orderBy('agent.last_name', $sortDirection);
                $query->orderBy('agent.first_name', $sortDirection);
                break;
            case 'matter':
                $query->orderBy('latest_matter.matter_title', $sortDirection);
                break;
            case 'company':
                if ($sponsorSort) {
                    $companyId = $this->sponsorCompanyIdSql('latest_matter.client_id', 'latest_matter.matter_id');
                    $query->orderByRaw("(SELECT c.company_name FROM companies c WHERE c.id = ({$companyId})) {$sortDirection} NULLS {$nullsLast}");
                }
                break;
            case 'visa_expiry':
                if ($sponsorSort) {
                    $approvalEndSql = '('.$this->sponsorApprovalEndSql('latest_matter.client_id', 'latest_matter.matter_id').')';
                    $query->orderByRaw("{$approvalEndSql} {$sortDirection} NULLS {$nullsLast}");
                    break;
                }
                $visaExpirySql = '('.CurrentVisaExpiry::sql('admins').')';
                $query->orderByRaw("CASE WHEN {$visaExpirySql} IS NULL OR {$visaExpirySql}::text = '0000-00-00' THEN 1 ELSE 0 END ASC");
                $query->orderByRaw("{$visaExpirySql} {$sortDirection} NULLS {$nullsLast}");
                break;
            case 'deadline':
                $query->orderByRaw('latest_matter.deadline '.$sortDirection.' NULLS '.$nullsLast);
                break;
        }
    }

    protected function sortChecklistCollection(Collection $collection, Request $request, array $config = []): Collection
    {
        $sortField = $request->get('sort');
        $sortDirection = strtolower($request->get('direction', 'asc')) === 'desc' ? 'desc' : 'asc';
        $multiplier = $sortDirection === 'asc' ? 1 : -1;

        $sponsorSheet = $this->isSponsorSheet($config);
        $valueFor = static function ($row, string $field) use ($sponsorSheet) {
            switch ($field) {
                case 'crm_ref':
                    return strtolower((string) ($row->crm_ref ?? ''));
                case 'name':
                    return strtolower(trim(($row->last_name ?? '').' '.($row->first_name ?? '')));
                case 'company':
                    return strtolower(trim((string) ($row->company_name ?? '')));
                case 'dob':
                    return (string) ($row->dob ?? '');
                case 'visa_expiry':
                    $expiry = $sponsorSheet ? ($row->approval_end ?? null) : ($row->visa_expiry ?? null);

                    return ($expiry && $expiry !== '0000-00-00') ? (string) $expiry : '9999-99-99';
                case 'deadline':
                    $dl = $row->deadline ?? null;

                    return $dl ? (string) $dl : '9999-99-99';
                case 'assignee':
                    return strtolower(trim((string) ($row->assignee_name ?? '')));
                case 'matter':
                    return strtolower((string) ($row->matter_title ?? ''));
                default:
                    return '';
            }
        };

        return $collection->sort(function ($a, $b) use ($sortField, $multiplier, $valueFor, $config) {
            $aUrgent = $this->visaExpiryIsWithinDays($this->checklistUrgencyDate($a, $config), 3) ? 0 : 1;
            $bUrgent = $this->visaExpiryIsWithinDays($this->checklistUrgencyDate($b, $config), 3) ? 0 : 1;
            if ($aUrgent !== $bUrgent) {
                return $aUrgent <=> $bUrgent;
            }
            if ($aUrgent === 0) {
                return strcmp((string) $this->checklistUrgencyDate($a, $config), (string) $this->checklistUrgencyDate($b, $config));
            }

            $aPin = ! empty($a->is_pinned) ? 1 : 0;
            $bPin = ! empty($b->is_pinned) ? 1 : 0;
            if ($bPin !== $aPin) {
                return $bPin <=> $aPin;
            }

            $aHold = (($a->tr_checklist_status ?? 'active') === 'hold') ? 1 : 0;
            $bHold = (($b->tr_checklist_status ?? 'active') === 'hold') ? 1 : 0;
            if ($aHold !== $bHold) {
                return $aHold <=> $bHold;
            }

            $va = $valueFor($a, (string) $sortField);
            $vb = $valueFor($b, (string) $sortField);
            if ($va === $vb) {
                return 0;
            }

            return ($va < $vb ? -1 : 1) * $multiplier;
        })->values();
    }

    protected function isSponsorSheet(array $config): bool
    {
        return ! empty($config['sponsor_sheet']);
    }

    protected function sponsorTablesReady(): bool
    {
        return Schema::hasTable('companies')
            && Schema::hasTable('company_nominations')
            && Schema::hasTable('company_sponsorships');
    }

    /**
     * Match a nomination by legacy primary client_matter_id and/or pivot links.
     */
    protected function nominationMatchesMatterSql(string $nominationAlias, string $matterIdColumn): string
    {
        $primary = "{$nominationAlias}.client_matter_id = {$matterIdColumn}";
        if (! Schema::hasTable('company_nomination_client_matter')) {
            return $primary;
        }

        return "({$primary} OR EXISTS ("
            .'SELECT 1 FROM company_nomination_client_matter cncm '
            ."WHERE cncm.company_nomination_id = {$nominationAlias}.id "
            ."AND cncm.client_matter_id = {$matterIdColumn}"
            .'))';
    }

    protected function sponsorTypeLabel(?string $nick, array $config): string
    {
        $key = strtolower(trim((string) $nick));
        $labels = $config['sponsor_type_labels'] ?? [];
        if ($key !== '' && isset($labels[$key])) {
            return (string) $labels[$key];
        }

        return 'Sponsor';
    }

    protected function checklistUrgencyDate(object $row, array $config): mixed
    {
        if ($this->isSponsorSheet($config)) {
            return $row->approval_end ?? null;
        }

        return $row->visa_expiry ?? null;
    }

    protected function sponsorClientIdColumn(string $matterAlias): string
    {
        return match ($matterAlias) {
            'latest_matter' => 'latest_matter.client_id',
            'cm' => 'cm.client_id',
            default => 'admins.id',
        };
    }

    protected function sponsorMatterIdColumn(string $matterAlias): string
    {
        return match ($matterAlias) {
            'latest_matter' => 'latest_matter.matter_id',
            'cm' => 'cm.id',
            default => 'NULL',
        };
    }

    protected function sponsorCompanyIdSql(string $clientIdColumn, string $matterIdColumn): string
    {
        $match = $this->nominationMatchesMatterSql('cn', $matterIdColumn);

        return 'COALESCE('
            ."(SELECT cn.company_id FROM company_nominations cn WHERE {$match} ORDER BY cn.sort_order ASC NULLS LAST, cn.id ASC LIMIT 1), "
            ."(SELECT c.id FROM companies c WHERE c.admin_id = {$clientIdColumn} ORDER BY c.id ASC LIMIT 1)"
            .')';
    }

    protected function sponsorApprovalEndSql(string $clientIdColumn, string $matterIdColumn): string
    {
        $companyId = '('.$this->sponsorCompanyIdSql($clientIdColumn, $matterIdColumn).')';
        $match = $this->nominationMatchesMatterSql('cn', $matterIdColumn);

        return 'COALESCE('
            ."(SELECT cn.expiry_date FROM company_nominations cn WHERE {$match} ORDER BY cn.sort_order ASC NULLS LAST, cn.id ASC LIMIT 1), "
            ."(SELECT cs.sponsorship_end_date FROM company_sponsorships cs WHERE cs.company_id = {$companyId} ORDER BY cs.sort_order ASC NULLS LAST, cs.id ASC LIMIT 1), "
            ."(SELECT c.sponsorship_end_date FROM companies c WHERE c.id = {$companyId})"
            .')';
    }

    /**
     * @return list<Expression>
     */
    protected function sponsorSheetSelects(string $clientIdColumn, string $matterIdColumn): array
    {
        if (! $this->sponsorTablesReady()) {
            return [
                DB::raw('NULL::text AS company_name'),
                DB::raw('NULL::text AS company_trading_name'),
                DB::raw('NULL::text AS sponsor_trn'),
                DB::raw('NULL::text AS sponsor_nominee'),
                DB::raw('NULL::text AS sponsor_occupation'),
                DB::raw('NULL::date AS approval_end'),
                DB::raw('NULL::boolean AS lmt_required'),
                DB::raw('NULL::date AS lmt_start_date'),
                DB::raw('NULL::date AS lmt_end_date'),
                DB::raw('NULL::boolean AS lmt_use_advertisements'),
                DB::raw('NULL::text AS lmt_ad1_publication'),
                DB::raw('NULL::date AS lmt_ad1_opened_on'),
                DB::raw('NULL::date AS lmt_ad1_closed_on'),
                DB::raw('NULL::text AS lmt_ad2_publication'),
                DB::raw('NULL::date AS lmt_ad2_opened_on'),
                DB::raw('NULL::date AS lmt_ad2_closed_on'),
                DB::raw('NULL::boolean AS regional_sponsorship'),
                DB::raw('NULL::boolean AS adverse_information'),
            ];
        }

        $companyId = '('.$this->sponsorCompanyIdSql($clientIdColumn, $matterIdColumn).')';
        $match = $this->nominationMatchesMatterSql('cn', $matterIdColumn);
        $nomination = static function (string $column) use ($match): string {
            return "SELECT {$column} FROM company_nominations cn WHERE {$match} ORDER BY cn.sort_order ASC NULLS LAST, cn.id ASC LIMIT 1";
        };

        $trn = 'COALESCE('
            .'NULLIF(TRIM(('.$nomination('cn.trn').")), ''), "
            ."NULLIF(TRIM((SELECT cs.trn FROM company_sponsorships cs WHERE cs.company_id = {$companyId} ORDER BY cs.sort_order ASC NULLS LAST, cs.id ASC LIMIT 1)), ''), "
            ."NULLIF(TRIM((SELECT c.trn FROM companies c WHERE c.id = {$companyId})), '')"
            .')';

        $linkedNominee = 'COALESCE('
            .'NULLIF(TRIM(('.$nomination('cn.nominated_person_name').")), ''), "
            ."NULLIF(TRIM((SELECT CONCAT(COALESCE(na.first_name, ''), ' ', COALESCE(na.last_name, '')) FROM company_nominations cn INNER JOIN admins na ON na.id = cn.nominated_client_id WHERE {$match} ORDER BY cn.sort_order ASC NULLS LAST, cn.id ASC LIMIT 1)), '')"
            .')';
        $nominationCount = "(SELECT COUNT(*) FROM company_nominations cn WHERE cn.company_id = {$companyId})";
        $onlyNominee = "NULLIF(TRIM((SELECT COALESCE(NULLIF(TRIM(cn.nominated_person_name), ''), NULLIF(TRIM(CONCAT(COALESCE(na.first_name, ''), ' ', COALESCE(na.last_name, ''))), '')) FROM company_nominations cn LEFT JOIN admins na ON na.id = cn.nominated_client_id WHERE cn.company_id = {$companyId} ORDER BY cn.sort_order ASC NULLS LAST, cn.id ASC LIMIT 1)), '')";
        $nominee = 'CASE '
            ."WHEN NULLIF({$linkedNominee}, '') IS NOT NULL THEN {$linkedNominee} "
            ."WHEN {$nominationCount} = 1 THEN {$onlyNominee} "
            ."WHEN {$nominationCount} > 1 THEN {$nominationCount}::text || ' nominations' "
            .'ELSE NULL END';

        $linkedOccupation = 'NULLIF(TRIM(CONCAT('
            .'COALESCE(('.$nomination('cn.position_title')."), ''), "
            .'CASE WHEN NULLIF(TRIM(COALESCE(('.$nomination('cn.anzsco_code')."), '')), '') IS NULL THEN '' "
            ."ELSE CONCAT(' (', TRIM((".$nomination('cn.anzsco_code').")), ')') END"
            .")), '')";
        $onlyOccupation = "NULLIF(TRIM((SELECT CONCAT(COALESCE(cn.position_title, ''), CASE WHEN NULLIF(TRIM(COALESCE(cn.anzsco_code, '')), '') IS NULL THEN '' ELSE CONCAT(' (', TRIM(cn.anzsco_code), ')') END) FROM company_nominations cn WHERE cn.company_id = {$companyId} ORDER BY cn.sort_order ASC NULLS LAST, cn.id ASC LIMIT 1)), '')";
        $occupation = 'CASE '
            ."WHEN {$linkedOccupation} IS NOT NULL THEN {$linkedOccupation} "
            ."WHEN {$nominationCount} = 1 THEN {$onlyOccupation} "
            .'ELSE NULL END';

        return [
            DB::raw("(SELECT c.company_name FROM companies c WHERE c.id = {$companyId}) AS company_name"),
            DB::raw("(SELECT NULLIF(TRIM(c.trading_name), '') FROM companies c WHERE c.id = {$companyId}) AS company_trading_name"),
            DB::raw("({$trn}) AS sponsor_trn"),
            DB::raw("({$nominee}) AS sponsor_nominee"),
            DB::raw("({$occupation}) AS sponsor_occupation"),
            DB::raw('('.$this->sponsorApprovalEndSql($clientIdColumn, $matterIdColumn).') AS approval_end'),
            DB::raw('COALESCE('
                ."(SELECT cm_lmt.lmt_required FROM client_matters cm_lmt WHERE cm_lmt.id = {$matterIdColumn}), "
                ."(SELECT c.lmt_required FROM companies c WHERE c.id = {$companyId})"
                .') AS lmt_required'),
            DB::raw('COALESCE('
                ."(SELECT cm_lmt.lmt_start_date FROM client_matters cm_lmt WHERE cm_lmt.id = {$matterIdColumn}), "
                ."(SELECT c.lmt_start_date FROM companies c WHERE c.id = {$companyId})"
                .') AS lmt_start_date'),
            DB::raw('COALESCE('
                ."(SELECT cm_lmt.lmt_end_date FROM client_matters cm_lmt WHERE cm_lmt.id = {$matterIdColumn}), "
                ."(SELECT c.lmt_end_date FROM companies c WHERE c.id = {$companyId})"
                .') AS lmt_end_date'),
            DB::raw("(SELECT cm_lmt.lmt_use_advertisements FROM client_matters cm_lmt WHERE cm_lmt.id = {$matterIdColumn}) AS lmt_use_advertisements"),
            DB::raw("(SELECT cm_lmt.lmt_ad1_publication FROM client_matters cm_lmt WHERE cm_lmt.id = {$matterIdColumn}) AS lmt_ad1_publication"),
            DB::raw("(SELECT cm_lmt.lmt_ad1_opened_on FROM client_matters cm_lmt WHERE cm_lmt.id = {$matterIdColumn}) AS lmt_ad1_opened_on"),
            DB::raw("(SELECT cm_lmt.lmt_ad1_closed_on FROM client_matters cm_lmt WHERE cm_lmt.id = {$matterIdColumn}) AS lmt_ad1_closed_on"),
            DB::raw("(SELECT cm_lmt.lmt_ad2_publication FROM client_matters cm_lmt WHERE cm_lmt.id = {$matterIdColumn}) AS lmt_ad2_publication"),
            DB::raw("(SELECT cm_lmt.lmt_ad2_opened_on FROM client_matters cm_lmt WHERE cm_lmt.id = {$matterIdColumn}) AS lmt_ad2_opened_on"),
            DB::raw("(SELECT cm_lmt.lmt_ad2_closed_on FROM client_matters cm_lmt WHERE cm_lmt.id = {$matterIdColumn}) AS lmt_ad2_closed_on"),
            DB::raw('COALESCE('
                ."(SELECT cs.regional_sponsorship FROM company_sponsorships cs WHERE cs.company_id = {$companyId} ORDER BY cs.sort_order ASC NULLS LAST, cs.id ASC LIMIT 1), "
                ."(SELECT c.regional_sponsorship FROM companies c WHERE c.id = {$companyId})"
                .') AS regional_sponsorship'),
            DB::raw('COALESCE('
                ."(SELECT cs.adverse_information FROM company_sponsorships cs WHERE cs.company_id = {$companyId} ORDER BY cs.sort_order ASC NULLS LAST, cs.id ASC LIMIT 1), "
                ."(SELECT c.adverse_information FROM companies c WHERE c.id = {$companyId})"
                .') AS adverse_information'),
        ];
    }

    /**
     * True when a visa expiry date falls on today or within the next $days days.
     */
    protected function visaExpiryIsWithinDays(mixed $expiry, int $days): bool
    {
        if ($expiry === null || $expiry === '' || $expiry === '0000-00-00') {
            return false;
        }

        try {
            $date = Carbon::parse($expiry)->startOfDay();
        } catch (\Exception $e) {
            return false;
        }

        $today = Carbon::today();

        return $date->greaterThanOrEqualTo($today) && $date->lessThanOrEqualTo($today->copy()->addDays($days));
    }

    /**
     * Attach the Application Lodged date for each matter on the TR and Student Lodged tabs.
     * A stored matter date is kept after later stage moves. Rows without a stored date
     * still fall back to the matching activity log.
     */
    protected function attachLodgementDates(Collection $rows): void
    {
        if ($rows->isEmpty()) {
            return;
        }

        $rowsNeedingLogDate = $rows->filter(function ($row) {
            $storedDate = VisaSheetLodgement::displayDate($row->lodgement_date ?? null, null);
            $row->lodgement_date = $storedDate;

            return $storedDate === null;
        });

        if ($rowsNeedingLogDate->isEmpty()
            || ! Schema::hasTable('activities_logs')
            || ! Schema::hasTable('client_matters')) {
            return;
        }

        $clientIds = $rowsNeedingLogDate->pluck('client_id')->filter()->unique()->values();
        if ($clientIds->isEmpty()) {
            return;
        }

        $matterCounts = DB::table('client_matters')
            ->whereIn('client_id', $clientIds)
            ->selectRaw('client_id, COUNT(*) as matter_count')
            ->groupBy('client_id')
            ->pluck('matter_count', 'client_id');

        $logs = DB::table('activities_logs')
            ->whereIn('client_id', $clientIds)
            ->where('activity_type', 'stage')
            ->where('description', 'like', '%Application Lodged%')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['client_id', 'subject', 'description', 'created_at']);

        foreach ($rowsNeedingLogDate as $row) {
            $clientId = (int) ($row->client_id ?? 0);
            $row->lodgement_date = VisaSheetLodgement::displayDate(
                null,
                VisaSheetLodgement::latestDateForMatter(
                    $logs,
                    $clientId,
                    (string) ($row->client_unique_matter_no ?? ''),
                    (int) ($matterCounts[$clientId] ?? $matterCounts[(string) $clientId] ?? 0)
                )
            );

            if ($row->lodgement_date !== null) {
                VisaSheetLodgement::storeDateIfEmpty(
                    (int) ($row->matter_internal_id ?? 0),
                    $row->lodgement_date
                );
            }
        }
    }

    /**
     * Related Employer / File Status are hidden on TR, Visitor, Student, Partner, and Parents.
     * Other non-sponsor sheets (e.g. PR, ART, Employer Sponsored applicants) still show them.
     */
    protected function shouldShowRelatedEmployerColumns(string $visaType, array $config): bool
    {
        if ($this->isSponsorSheet($config)) {
            return false;
        }

        return ! in_array($visaType, ['tr', 'visitor', 'student', 'partner', 'parents'], true);
    }

    /**
     * Attach employer nominations for the clients on this page.
     * One query for the page, keyed by the nominated client.
     */
    protected function attachRelatedEmployers(Collection $rows): void
    {
        if ($rows->isEmpty() || ! Schema::hasTable('company_nominations') || ! Schema::hasTable('companies')) {
            return;
        }

        $clientIds = $rows->pluck('client_id')->filter()->unique()->values();
        if ($clientIds->isEmpty()) {
            return;
        }

        $grouped = DB::table('company_nominations as cn')
            ->join('companies as c', 'c.id', '=', 'cn.company_id')
            ->whereIn('cn.nominated_client_id', $clientIds->all())
            ->orderBy('cn.sort_order')
            ->orderByDesc('cn.id')
            ->get([
                'cn.nominated_client_id',
                'c.company_name',
                'c.admin_id',
                'cn.status',
            ])
            ->groupBy('nominated_client_id');

        foreach ($rows as $row) {
            $row->related_employers = $grouped->get($row->client_id, collect())->values();
        }
    }

    protected function countActiveFilters(Request $request, array $config = []): int
    {
        $count = 0;
        if ($request->filled('branch')) {
            $count++;
        }
        if ($request->filled('assignee') && $request->input('assignee') !== 'all') {
            $count++;
        }
        if ($request->filled('current_stage')) {
            $count++;
        }
        if ($request->filled('visa_expiry_from')) {
            $count++;
        }
        if ($request->filled('visa_expiry_to')) {
            $count++;
        }
        if ($request->filled('deadline_from')) {
            $count++;
        }
        if ($request->filled('deadline_to')) {
            $count++;
        }
        if ($request->filled('matter_type')) {
            $count++;
        }
        if ($this->hasRefusedVisaTypeFeature($config) && $request->filled('refused_visa_type')) {
            $count++;
        }
        if ($request->filled('search')) {
            $count++;
        }
        foreach (['handling_office', 'migration_agent', 'person_responsible', 'person_assisting', 'visa_subclass', 'nominating_state', 'chip'] as $visaSheetFilter) {
            if ($request->filled($visaSheetFilter)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * SELECT fragment for refused_visa_type when sheet config enables the feature.
     * Sheets that derive the category from the matter ignore the stored column.
     */
    protected function refusedVisaTypeSelectColumn(array $config, string $refAlias, string $titleExpr = 'm.title', string $nickExpr = 'm.nick_name'): Expression|string
    {
        if (! $this->hasRefusedVisaTypeFeature($config)) {
            return DB::raw('NULL as refused_visa_type');
        }

        if (VisaSheetCategory::derivesFromMatter($config)) {
            $case = VisaSheetCategory::sqlCase($titleExpr, $nickExpr, $this->getRefusedVisaTypeSuggestRules($config));

            return DB::raw($case.' as refused_visa_type');
        }

        return "{$refAlias}.refused_visa_type";
    }

    protected function calculatePaymentsForMatter(int|string|null $clientId, int|string|null $matterInternalId): array
    {
        if (! $clientId || ! $matterInternalId) {
            return ['total' => '0.00', 'pending' => '0.00'];
        }
        // Full amount received for this matter: client-fund deposits plus finalized office receipts.
        // Withdrawals and refunds stay in the ledger and are not subtracted.
        $total = (float) DB::table('account_client_receipts')
            ->where('client_id', $clientId)
            ->where('client_matter_id', $matterInternalId)
            ->where(function ($q) {
                $q->where(function ($q1) {
                    // Client fund: only Deposits (exclude Fee Transfers which have deposit_amount=0)
                    $q1->where('receipt_type', 1)
                        ->where(function ($q2) {
                            $q2->where('client_fund_ledger_type', 'Deposit')
                                ->orWhereNull('client_fund_ledger_type');
                        });
                })->orWhere(function ($q2) {
                    $q2->where('receipt_type', 2)->where('save_type', 'final'); // Office receipts (finalized only)
                });
            })
            ->where(function ($q) {
                $q->whereNull('void_fee_transfer')->orWhere('void_fee_transfer', '!=', 1);
            })
            ->where(function ($q) {
                $q->whereNull('void_invoice')->orWhere('void_invoice', '!=', 1);
            })
            ->sum(DB::raw('COALESCE(deposit_amount, 0)'));
        $pending = (float) DB::table('account_client_receipts')
            ->where('client_id', $clientId)
            ->where('client_matter_id', $matterInternalId)
            ->where('receipt_type', 3)
            ->where(function ($q) {
                $q->whereNull('void_fee_transfer')->orWhere('void_fee_transfer', '!=', 1);
            })
            ->sum(DB::raw('COALESCE(balance_amount, 0)'));

        // Keep a plain number. A thousands comma ("3,850.00") is truncated to 3
        // when the sheet casts the value back to a float.
        return ['total' => round($total, 2), 'pending' => round($pending, 2)];
    }

    /**
     * Toggle pin status for a matter in the sheet.
     */
    public function togglePin(Request $request, string $visaType)
    {
        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet($visaType)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $config = $this->getVisaTypeConfig($visaType);
        if (! $config) {
            return response()->json(['success' => false, 'message' => 'Invalid visa type'], 404);
        }

        $clientId = $request->input('client_id');
        $matterInternalId = $request->input('matter_internal_id');

        if (! $clientId || ! $matterInternalId) {
            return response()->json(['success' => false, 'message' => 'Missing required parameters'], 400);
        }

        $refTable = $config['reference_table'];
        $refType = $config['reference_type'] ?? $visaType;

        if (! Schema::hasTable($refTable)) {
            return response()->json(['success' => false, 'message' => 'Reference table not found'], 404);
        }

        if ($refTable === 'client_matter_references' && (empty($refType) || $refType === '')) {
            return response()->json(['success' => false, 'message' => 'Visa type config missing reference_type'], 500);
        }

        try {
            $query = DB::table($refTable)
                ->where('client_id', $clientId)
                ->where('client_matter_id', $matterInternalId);
            if (! empty($refType) && $refTable === 'client_matter_references') {
                $query->where('type', $refType);
            }
            $reference = $query->first();

            if ($reference) {
                // Toggle existing pin
                $newPinStatus = ! ($reference->is_pinned ?? false);
                $updateQuery = DB::table($refTable)
                    ->where('client_id', $clientId)
                    ->where('client_matter_id', $matterInternalId);
                if (! empty($refType) && $refTable === 'client_matter_references') {
                    $updateQuery->where('type', $refType);
                }
                $pinUpdate = [
                    'is_pinned' => $newPinStatus,
                    'updated_by' => Auth::id(),
                    'updated_at' => now(),
                ];
                if (Schema::hasColumn($refTable, 'verified_by')) {
                    $pinUpdate['verified_by'] = $newPinStatus ? Auth::id() : null;
                }
                $updateQuery->update($pinUpdate);
            } else {
                // Create new reference record with pin
                $insertData = [
                    'client_id' => $clientId,
                    'client_matter_id' => $matterInternalId,
                    'is_pinned' => true,
                    'created_by' => Auth::id(),
                    'updated_by' => Auth::id(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                if ($refTable === 'client_matter_references') {
                    $insertData['type'] = $refType;
                }
                if (Schema::hasColumn($refTable, 'verified_by')) {
                    $insertData['verified_by'] = Auth::id();
                }
                DB::table($refTable)->insert($insertData);
                $newPinStatus = true;
            }

            $this->recordSheetVerificationActivity((int) $clientId, (int) $matterInternalId, (bool) $newPinStatus);

            $verifierName = $newPinStatus ? $this->currentStaffDisplayName() : null;

            return response()->json([
                'success' => true,
                'is_pinned' => $newPinStatus,
                'verified_by_name' => $verifierName,
                'verified_star_title' => $this->verifiedStarTitle((bool) $newPinStatus, $verifierName),
                'message' => $newPinStatus ? 'Marked as verified' : 'Verification removed',
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Error updating verification: '.$e->getMessage()], 500);
        }
    }

    /**
     * Write the verifying staff member onto the file activity feed.
     */
    protected function recordSheetVerificationActivity(int $clientId, int $matterInternalId, bool $verified): void
    {
        $matter = DB::table('client_matters as cm')
            ->leftJoin('matters as m', 'm.id', '=', 'cm.sel_matter_id')
            ->where('cm.id', $matterInternalId)
            ->first(['cm.client_unique_matter_no', 'm.title']);

        $matterRef = trim((string) ($matter?->client_unique_matter_no ?? ''));
        $matterTitle = trim((string) ($matter?->title ?? ''));
        $fileLabel = $matterRef !== '' ? $matterRef : ($matterTitle !== '' ? $matterTitle : 'file');

        $staffName = $this->currentStaffDisplayName();

        $subject = $verified
            ? 'verified the file - '.$fileLabel
            : 'removed file verification - '.$fileLabel;

        $description = '<p><strong>'.($verified ? 'Verified By' : 'Removed By').':</strong> '.e($staffName).'</p>';
        if ($matterTitle !== '' && $matterTitle !== $fileLabel) {
            $description .= '<p><strong>Matter:</strong> '.e($matterTitle).'</p>';
        }

        $this->logClientActivity($clientId, $subject, $description, 'activity');
    }

    protected function needToUpdateSelectColumn(string $refAlias): Expression|string
    {
        if (! Schema::hasColumn('client_matter_references', 'need_to_update')) {
            return DB::raw('NULL as need_to_update');
        }

        return "{$refAlias}.need_to_update";
    }

    protected function verifiedByNameSelect(string $refAlias): Expression|string
    {
        if (! Schema::hasColumn('client_matter_references', 'verified_by')) {
            return DB::raw('NULL as verified_by_name');
        }

        return DB::raw("(SELECT TRIM(CONCAT(COALESCE(verifier.first_name, ''), ' ', COALESCE(verifier.last_name, ''))) FROM staff AS verifier WHERE verifier.id = {$refAlias}.verified_by) AS verified_by_name");
    }

    protected function verifiedStarTitle(bool $verified, ?string $name): string
    {
        if (! $verified) {
            return 'Mark as verified';
        }

        $name = trim((string) $name);

        return $name !== '' ? 'Verified by '.$name : 'Verified';
    }

    protected function currentStaffDisplayName(): string
    {
        $staff = Auth::user();
        if ($staff === null) {
            return 'Staff';
        }

        $staffName = trim(($staff->first_name ?? '').' '.($staff->last_name ?? ''));

        return $staffName !== '' ? $staffName : ($staff->email ?? 'Staff');
    }

    /**
     * Update checklist tab status (active, hold, convert_to_client, discontinue) on client_matters.
     * Applies to both clients and leads — same column per visa sheet type.
     */
    public function updateChecklistStatus(Request $request, string $visaType)
    {
        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet($visaType)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $config = $this->getVisaTypeConfig($visaType);
        if (! $config) {
            return response()->json(['success' => false, 'message' => 'Invalid visa type'], 404);
        }

        $checklistCol = $config['checklist_status_column'] ?? '';
        if ($checklistCol === '' || ! Schema::hasColumn('client_matters', $checklistCol)) {
            return response()->json(['success' => false, 'message' => 'Checklist status is not available'], 500);
        }

        $matterInternalId = (int) $request->input('matter_internal_id', 0);
        $status = strtolower(trim((string) $request->input('status', '')));

        $allowed = ['active', 'hold', 'convert_to_client', 'discontinue'];
        if ($matterInternalId <= 0 || ! in_array($status, $allowed, true)) {
            return response()->json(['success' => false, 'message' => 'Invalid matter or status'], 400);
        }

        $matterCondition = $this->getMatterCondition($config);

        $matterRow = DB::table('client_matters as cm')
            ->join('matters as m', 'm.id', '=', 'cm.sel_matter_id')
            ->where('cm.id', $matterInternalId)
            ->whereRaw($matterCondition)
            ->whereRaw('cm.matter_status = 1')
            ->select(
                'cm.id',
                'cm.client_id',
                'cm.workflow_id',
                'cm.workflow_stage_id',
                'cm.client_unique_matter_no'
            )
            ->first();

        if (! $matterRow) {
            return response()->json(['success' => false, 'message' => 'Matter not found or not on this sheet'], 404);
        }

        if (! StaffClientVisibility::canAccessClientOrLead((int) $matterRow->client_id, Auth::user())) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        try {
            $update = [
                $checklistCol => $status,
                'updated_at' => now(),
            ];

            $fromStageName = null;
            $toStageName = null;

            // Convert to client: move workflow to the configured post-Checklist stage (Ongoing tab).
            // Other statuses only update the checklist status column (existing behaviour).
            if ($status === 'convert_to_client') {
                $target = $this->resolveChecklistConvertToClientStage($config, $matterRow);
                if ($target !== null && (int) $target->id !== (int) ($matterRow->workflow_stage_id ?? 0)) {
                    $fromStage = $matterRow->workflow_stage_id
                        ? WorkflowStage::query()->find((int) $matterRow->workflow_stage_id)
                        : null;
                    $fromStageName = (string) ($fromStage->name ?? 'Checklist');
                    $toStageName = (string) ($target->name ?? '');
                    $update['workflow_stage_id'] = (int) $target->id;
                }
            }

            DB::table('client_matters')
                ->where('id', $matterInternalId)
                ->update($update);

            if ($toStageName !== null && $toStageName !== '') {
                $matterNo = $matterRow->client_unique_matter_no ?? ('ID: '.$matterInternalId);
                $this->logClientActivity(
                    (int) $matterRow->client_id,
                    $matterNo.' Stage: '.$fromStageName,
                    'moved the stage from <b>'.$fromStageName.'</b> to <b>'.$toStageName.'</b> (Convert to client)',
                    'stage'
                );
            }

            return response()->json([
                'success' => true,
                'message' => 'Status updated',
                'status' => $status,
                'workflow_stage' => $toStageName,
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Could not update status'], 500);
        }
    }

    /**
     * Resolve the post-Checklist stage for Convert to client (config name, else next after current).
     */
    protected function resolveChecklistConvertToClientStage(array $config, object $matterRow): ?WorkflowStage
    {
        $currentStageWorkflowId = null;
        if (! empty($matterRow->workflow_stage_id)) {
            $currentStageWorkflowId = WorkflowStage::query()
                ->where('id', (int) $matterRow->workflow_stage_id)
                ->value('workflow_id');
            $currentStageWorkflowId = $currentStageWorkflowId ? (int) $currentStageWorkflowId : null;
        }

        $stages = WorkflowStageNavigation::orderedStages(
            ! empty($matterRow->workflow_id) ? (int) $matterRow->workflow_id : null,
            $currentStageWorkflowId
        );

        if ($stages->isEmpty()) {
            return null;
        }

        $configuredName = trim((string) ($config['checklist_convert_to_client_stage'] ?? ''));
        $byName = $configuredName !== ''
            ? WorkflowStageNavigation::findByName($stages, $configuredName)
            : null;
        if ($byName !== null) {
            return $byName;
        }

        if (! empty($matterRow->workflow_stage_id)) {
            return WorkflowStageNavigation::nextAfter($stages, (int) $matterRow->workflow_stage_id);
        }

        return null;
    }

    /**
     * Create or update the sheet comment for a client matter reference row.
     */
    public function updateComment(Request $request, string $visaType)
    {
        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet($visaType)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $config = $this->getVisaTypeConfig($visaType);
        if (! $config) {
            return response()->json(['success' => false, 'message' => 'Invalid visa type'], 404);
        }

        $clientId = (int) $request->input('client_id', 0);
        $matterInternalId = (int) $request->input('matter_internal_id', 0);
        $comment = $request->input('comment');
        if (is_string($comment)) {
            $comment = trim($comment);
            if ($comment === '') {
                $comment = null;
            }
        } else {
            $comment = null;
        }

        if ($clientId <= 0 || $matterInternalId <= 0) {
            return response()->json(['success' => false, 'message' => 'Missing required parameters'], 400);
        }

        if ($comment !== null && mb_strlen($comment) > 5000) {
            return response()->json(['success' => false, 'message' => 'Comment must be 5000 characters or fewer'], 422);
        }

        $refTable = $config['reference_table'];
        $refType = $config['reference_type'] ?? $visaType;

        if (! Schema::hasTable($refTable)) {
            return response()->json(['success' => false, 'message' => 'Reference table not found'], 404);
        }

        if ($refTable === 'client_matter_references' && (empty($refType) || $refType === '')) {
            return response()->json(['success' => false, 'message' => 'Visa type config missing reference_type'], 500);
        }

        $matterCondition = $this->getMatterCondition($config);

        $matterRow = DB::table('client_matters as cm')
            ->join('matters as m', 'm.id', '=', 'cm.sel_matter_id')
            ->where('cm.id', $matterInternalId)
            ->where('cm.client_id', $clientId)
            ->whereRaw($matterCondition)
            ->whereRaw('cm.matter_status = 1')
            ->select('cm.id', 'cm.client_id')
            ->first();

        if (! $matterRow) {
            return response()->json(['success' => false, 'message' => 'Matter not found or not on this sheet'], 404);
        }

        if (! StaffClientVisibility::canAccessClientOrLead((int) $matterRow->client_id, Auth::user())) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        try {
            $query = DB::table($refTable)
                ->where('client_id', $clientId)
                ->where('client_matter_id', $matterInternalId);
            if (! empty($refType) && $refTable === 'client_matter_references') {
                $query->where('type', $refType);
            }
            $reference = $query->first();

            if ($reference) {
                $updateQuery = DB::table($refTable)
                    ->where('client_id', $clientId)
                    ->where('client_matter_id', $matterInternalId);
                if (! empty($refType) && $refTable === 'client_matter_references') {
                    $updateQuery->where('type', $refType);
                }
                $updateQuery->update([
                    'comments' => $comment,
                    'updated_by' => Auth::id(),
                    'updated_at' => now(),
                ]);
            } else {
                $insertData = [
                    'client_id' => $clientId,
                    'client_matter_id' => $matterInternalId,
                    'comments' => $comment,
                    'created_by' => Auth::id(),
                    'updated_by' => Auth::id(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                if ($refTable === 'client_matter_references') {
                    $insertData['type'] = $refType;
                }
                DB::table($refTable)->insert($insertData);
            }

            return response()->json([
                'success' => true,
                'message' => 'Comment saved',
                'comment' => $comment ?? '',
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Could not save comment'], 500);
        }
    }

    /**
     * Save the TR sheet Need To Update multi-select for a client matter row.
     */
    public function updateNeedToUpdate(Request $request, string $visaType)
    {
        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet($visaType)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $config = $this->getVisaTypeConfig($visaType);
        if (! $config || ! $this->hasNeedToUpdateFeature($config)) {
            return response()->json(['success' => false, 'message' => 'Not available for this sheet'], 404);
        }

        $clientId = (int) $request->input('client_id', 0);
        $matterInternalId = (int) $request->input('matter_internal_id', 0);
        $normalized = VisaSheetNeedToUpdate::normalize($request->input('need_to_update', []));

        if ($clientId <= 0 || $matterInternalId <= 0) {
            return response()->json(['success' => false, 'message' => 'Missing required parameters'], 400);
        }

        if ($normalized === null) {
            return response()->json(['success' => false, 'message' => 'Invalid Need To Update selection'], 422);
        }

        $refTable = $config['reference_table'];
        $refType = $config['reference_type'] ?? $visaType;

        if (! Schema::hasTable($refTable)) {
            return response()->json(['success' => false, 'message' => 'Reference table not found'], 404);
        }

        $matterCondition = $this->getMatterCondition($config);

        $matterRow = DB::table('client_matters as cm')
            ->join('matters as m', 'm.id', '=', 'cm.sel_matter_id')
            ->where('cm.id', $matterInternalId)
            ->where('cm.client_id', $clientId)
            ->whereRaw($matterCondition)
            ->whereRaw('cm.matter_status = 1')
            ->select('cm.id', 'cm.client_id')
            ->first();

        if (! $matterRow) {
            return response()->json(['success' => false, 'message' => 'Matter not found or not on this sheet'], 404);
        }

        if (! StaffClientVisibility::canAccessClientOrLead((int) $matterRow->client_id, Auth::user())) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $stored = VisaSheetNeedToUpdate::encode($normalized);

        try {
            $query = DB::table($refTable)
                ->where('client_id', $clientId)
                ->where('client_matter_id', $matterInternalId);
            if (! empty($refType) && $refTable === 'client_matter_references') {
                $query->where('type', $refType);
            }
            $reference = $query->first();

            if ($reference) {
                $updateQuery = DB::table($refTable)
                    ->where('client_id', $clientId)
                    ->where('client_matter_id', $matterInternalId);
                if (! empty($refType) && $refTable === 'client_matter_references') {
                    $updateQuery->where('type', $refType);
                }
                $updateQuery->update([
                    'need_to_update' => $stored,
                    'updated_by' => Auth::id(),
                    'updated_at' => now(),
                ]);
            } else {
                $insertData = [
                    'client_id' => $clientId,
                    'client_matter_id' => $matterInternalId,
                    'need_to_update' => $stored,
                    'created_by' => Auth::id(),
                    'updated_by' => Auth::id(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                if ($refTable === 'client_matter_references') {
                    $insertData['type'] = $refType;
                }
                DB::table($refTable)->insert($insertData);
            }

            return response()->json([
                'success' => true,
                'message' => 'Need To Update saved',
                'need_to_update' => $normalized,
                'label' => VisaSheetNeedToUpdate::labels($normalized),
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Could not save Need To Update'], 500);
        }
    }

    /**
     * Set refused visa / matter type on an ART Matters sheet reference row.
     */
    public function updateRefusedVisaType(Request $request, string $visaType)
    {
        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet($visaType)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $config = $this->getVisaTypeConfig($visaType);
        if (! $config || ! $this->hasRefusedVisaTypeFeature($config) || VisaSheetCategory::derivesFromMatter($config)) {
            return response()->json(['success' => false, 'message' => 'Not available for this sheet'], 404);
        }

        $clientId = (int) $request->input('client_id', 0);
        $matterInternalId = (int) $request->input('matter_internal_id', 0);
        $refusedType = trim((string) $request->input('refused_visa_type', ''));
        $allowed = $this->allowedRefusedVisaTypeKeys($config);

        if ($clientId <= 0 || $matterInternalId <= 0) {
            return response()->json(['success' => false, 'message' => 'Missing required parameters'], 400);
        }

        if ($refusedType !== '' && ! in_array($refusedType, $allowed, true)) {
            return response()->json(['success' => false, 'message' => 'Invalid refused visa type'], 422);
        }

        $refTable = $config['reference_table'];
        $refType = $config['reference_type'] ?? $visaType;
        $matterCondition = $this->getMatterCondition($config);

        $matterRow = DB::table('client_matters as cm')
            ->join('matters as m', 'm.id', '=', 'cm.sel_matter_id')
            ->where('cm.id', $matterInternalId)
            ->where('cm.client_id', $clientId)
            ->whereRaw($matterCondition)
            ->select('cm.id', 'cm.client_id')
            ->first();

        if (! $matterRow) {
            return response()->json(['success' => false, 'message' => 'Matter not found or not on this sheet'], 404);
        }

        if (! StaffClientVisibility::canAccessClientOrLead((int) $matterRow->client_id, Auth::user())) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $valueToStore = $refusedType === '' ? null : $refusedType;

        try {
            $query = DB::table($refTable)
                ->where('client_id', $clientId)
                ->where('client_matter_id', $matterInternalId);
            if ($refTable === 'client_matter_references') {
                $query->where('type', $refType);
            }
            $reference = $query->first();

            if ($reference) {
                DB::table($refTable)
                    ->where('client_id', $clientId)
                    ->where('client_matter_id', $matterInternalId)
                    ->when($refTable === 'client_matter_references', fn ($q) => $q->where('type', $refType))
                    ->update([
                        'refused_visa_type' => $valueToStore,
                        'updated_by' => Auth::id(),
                        'updated_at' => now(),
                    ]);
            } else {
                $insertData = [
                    'client_id' => $clientId,
                    'client_matter_id' => $matterInternalId,
                    'refused_visa_type' => $valueToStore,
                    'created_by' => Auth::id(),
                    'updated_by' => Auth::id(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                if ($refTable === 'client_matter_references') {
                    $insertData['type'] = $refType;
                }
                DB::table($refTable)->insert($insertData);
            }

            $label = $valueToStore === null
                ? ''
                : ($this->getRefusedVisaTypeOptions($config)[$valueToStore] ?? $valueToStore);

            return response()->json([
                'success' => true,
                'message' => $valueToStore === null
                    ? ($this->getRefusedVisaTypeLabel($config).' cleared')
                    : ($this->getRefusedVisaTypeLabel($config).' saved'),
                'refused_visa_type' => $valueToStore,
                'refused_visa_type_label' => $label,
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Could not save refused visa type'], 500);
        }
    }

    /**
     * Record a checklist reminder (email, sms, or phone) for a client matter on the visa sheet.
     */
    public function recordReminder(Request $request, string $visaType)
    {
        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet($visaType)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $config = $this->getVisaTypeConfig($visaType);
        if (! $config) {
            return response()->json(['success' => false, 'message' => 'Invalid visa type'], 404);
        }

        $matterInternalId = (int) $request->input('matter_internal_id', 0);
        $type = strtolower(trim((string) $request->input('type', '')));
        $allowed = ['email', 'sms', 'phone'];

        if ($matterInternalId <= 0 || ! in_array($type, $allowed, true)) {
            return response()->json(['success' => false, 'message' => 'Invalid matter or reminder type'], 400);
        }

        $matterCondition = $this->getMatterCondition($config);

        $matterRow = DB::table('client_matters as cm')
            ->join('matters as m', 'm.id', '=', 'cm.sel_matter_id')
            ->where('cm.id', $matterInternalId)
            ->whereRaw($matterCondition)
            ->whereRaw('cm.matter_status = 1')
            ->select('cm.id', 'cm.client_id')
            ->first();

        if (! $matterRow) {
            return response()->json(['success' => false, 'message' => 'Matter not found or not on this sheet'], 404);
        }

        if (! StaffClientVisibility::canAccessClientOrLead((int) $matterRow->client_id, Auth::user())) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $clientMatter = ClientMatter::find($matterInternalId);
        if (! $clientMatter || ! $clientMatter->recordMatterReminder($type, Auth::id())) {
            return response()->json(['success' => false, 'message' => 'Could not record reminder'], 422);
        }

        return response()->json([
            'success' => true,
            'message' => ucfirst($type).' reminder recorded',
            'reminded_at' => now()->format('d/m/Y'),
        ]);
    }

    /**
     * Attach a resolved client email to each checklist row (admins.email or first client_emails row).
     */
    protected function attachClientEmails(Collection $rows): void
    {
        if ($rows->isEmpty()) {
            return;
        }

        $clientIds = $rows->pluck('client_id')->filter()->unique()->values();
        if ($clientIds->isEmpty()) {
            return;
        }

        $adminEmails = DB::table('admins')->whereIn('id', $clientIds)->pluck('email', 'id');
        $fallbackEmails = collect();
        if (Schema::hasTable('client_emails')) {
            $fallbackEmails = DB::table('client_emails')
                ->whereIn('client_id', $clientIds)
                ->orderByRaw("CASE WHEN email_type = 'Personal' THEN 0 ELSE 1 END")
                ->orderBy('id')
                ->get(['client_id', 'email'])
                ->groupBy('client_id');
        }

        foreach ($rows as $row) {
            $clientId = (int) ($row->client_id ?? 0);
            $email = trim((string) ($adminEmails[$clientId] ?? ''));
            if ($email === '' && $fallbackEmails->has($clientId)) {
                $email = trim((string) ($fallbackEmails[$clientId]->first()->email ?? ''));
            }
            $row->client_email = $email;
        }
    }

    public function saveVisaApplicationSheetColumns(Request $request): JsonResponse
    {
        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet('pr')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $allowed = implode(',', array_keys(VisaApplicationSheetPresenter::toggleableTableColumns()));
        $validated = $request->validate([
            'visible_columns' => ['nullable', 'array'],
            'visible_columns.*' => ['string', 'in:'.$allowed],
        ]);

        $visibleColumns = VisaApplicationSheetPresenter::normalizeVisibleTableColumns(
            $validated['visible_columns'] ?? []
        );
        session(['visa_application_sheet_column_preferences' => $visibleColumns]);

        return response()->json([
            'success' => true,
            'visible_columns' => $visibleColumns,
        ]);
    }

    public function updateVisaApplicationSheetField(Request $request): JsonResponse
    {
        if (! $this->hasModuleAccess('20') || ! $this->canAccessCrmSheet('pr')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'client_id' => ['required', 'integer'],
            'matter_internal_id' => ['required', 'integer'],
            'field' => ['required', 'string', 'in:person_responsible,follow_up,next_action'],
            'value' => ['nullable', 'string', 'max:500'],
        ]);

        $config = $this->getVisaTypeConfig('pr');
        if (! $config) {
            return response()->json(['success' => false, 'message' => 'Visa Application Sheet is not configured.'], 404);
        }

        $matterCondition = $this->getMatterCondition($config);
        $matterRow = DB::table('client_matters as cm')
            ->join('matters as m', 'm.id', '=', 'cm.sel_matter_id')
            ->where('cm.id', (int) $validated['matter_internal_id'])
            ->where('cm.client_id', (int) $validated['client_id'])
            ->whereRaw($matterCondition)
            ->select('cm.id', 'cm.client_id')
            ->first();
        if (! $matterRow) {
            return response()->json(['success' => false, 'message' => 'Matter not found or not on this sheet'], 404);
        }

        if (! StaffClientVisibility::canAccessClientOrLead((int) $matterRow->client_id, Auth::user())) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $matter = ClientMatter::query()->find((int) $matterRow->id);
        $client = Admin::query()->find((int) $matterRow->client_id);
        if (! $matter || ! $client) {
            return response()->json(['success' => false, 'message' => 'Matter not found.'], 404);
        }

        $value = trim((string) ($validated['value'] ?? ''));
        if ($validated['field'] === 'follow_up' && $value !== '') {
            $value = VisaApplicationSheetPresenter::isoDate($value);
            if ($value === '') {
                return response()->json(['success' => false, 'message' => 'Follow-up date is invalid.'], 422);
            }
        }
        if ($validated['field'] === 'person_responsible' && $value !== '' && ! ctype_digit($value)) {
            return response()->json(['success' => false, 'message' => 'Person responsible is invalid.'], 422);
        }

        $input = match ($validated['field']) {
            'person_responsible' => ['person_responsible' => $value !== '' ? (int) $value : null],
            'follow_up' => ['followUp' => $value !== '' ? $value : null],
            default => ['nextAction' => $value],
        };

        VisaApplicationWorkflowPanel::saveFields($matter, $client, $input);
        VisaApplicationWorkflowPanel::recordHistory($matter, 'Visa Application Sheet updated');

        return response()->json([
            'success' => true,
            'message' => 'Saved.',
            'value' => $value,
        ]);
    }

    /**
     * @param  Collection<int, object>  $rows
     */
    protected function attachVisaApplicationSheetRows(Collection $rows): void
    {
        if ($rows->isEmpty()) {
            return;
        }

        $matterIds = $rows->pluck('matter_internal_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $matters = $matterIds->isEmpty()
            ? collect()
            : ClientMatter::query()->whereIn('id', $matterIds)->get()->keyBy('id');

        $requestsByMatter = collect();
        $tasksByMatter = collect();
        if ($matterIds->isNotEmpty() && Schema::hasTable('visa_workflow_requests')) {
            $requestsByMatter = VisaWorkflowRequest::query()
                ->whereIn('client_matter_id', $matterIds)
                ->orderBy('id')
                ->get()
                ->groupBy('client_matter_id');
        }
        if ($matterIds->isNotEmpty() && Schema::hasTable('visa_workflow_tasks')) {
            $tasksByMatter = VisaWorkflowTask::query()
                ->whereIn('client_matter_id', $matterIds)
                ->orderBy('id')
                ->get()
                ->groupBy('client_matter_id');
        }

        $staffIds = $rows->pluck('sel_person_responsible')
            ->merge($rows->pluck('sel_person_assisting'))
            ->merge($rows->pluck('assignee_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        $staffNames = $staffIds->isEmpty()
            ? collect()
            : Staff::query()->whereIn('id', $staffIds)->get(['id', 'first_name', 'last_name'])
                ->mapWithKeys(fn (Staff $staff) => [
                    (int) $staff->id => trim(($staff->first_name ?? '').' '.($staff->last_name ?? '')),
                ]);

        foreach ($rows as $row) {
            $matterId = (int) ($row->matter_internal_id ?? 0);
            $matter = $matters->get($matterId);
            $workflowData = $matter
                ? VisaApplicationWorkflowPanel::resolvedData($matter)
                : [];
            if ($workflowData === [] && ! empty($row->visa_workflow_data)) {
                $raw = $row->visa_workflow_data;
                $workflowData = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
            }
            if (trim((string) ($workflowData['followUp'] ?? '')) === '' && ! empty($row->followup_date)) {
                $workflowData['followUp'] = VisaApplicationSheetPresenter::isoDate($row->followup_date);
            }

            $requestPayloads = [];
            foreach ($requestsByMatter->get($matterId, collect()) as $requestRow) {
                $requestPayloads[] = VisaApplicationWorkflowPanel::requestPayload($requestRow);
            }
            $taskPayloads = [];
            foreach ($tasksByMatter->get($matterId, collect()) as $taskRow) {
                $taskPayloads[] = [
                    'title' => (string) $taskRow->title,
                    'task_type' => (string) $taskRow->task_type,
                    'due_date_iso' => $taskRow->due_date ? $taskRow->due_date->toDateString() : '',
                    'is_done' => (bool) $taskRow->is_done,
                ];
            }

            $stageName = (string) ($row->application_stage ?? '');
            $alerts = VisaApplicationWorkflowPanel::alerts($workflowData, $stageName, $requestPayloads, $taskPayloads);
            $responsibleId = (int) ($workflowData['person_responsible'] ?? $row->sel_person_responsible ?? 0);
            $assistingId = (int) ($row->sel_person_assisting ?? 0);

            $row->sheet_visa = VisaApplicationSheetPresenter::visaLabel($workflowData, $row->matter_title ?? null, $row->matter_nick ?? null);
            $row->sheet_nomination = VisaApplicationSheetPresenter::nominationLabel($workflowData);
            $row->sheet_nomination_pill = VisaApplicationSheetPresenter::nominationPill($row->sheet_nomination);
            $row->sheet_nomination_detail = VisaApplicationSheetPresenter::nominationDetail($workflowData);
            $row->sheet_lodge_by = VisaApplicationSheetPresenter::isoDate($workflowData['lodgeBy'] ?? '');
            $row->sheet_lodge_by_display = VisaApplicationSheetPresenter::displayDate($row->sheet_lodge_by);
            $row->sheet_lodge_by_in_days = VisaApplicationSheetPresenter::inDays($row->sheet_lodge_by);
            $row->sheet_visa_lodged = VisaApplicationSheetPresenter::isoDate($workflowData['visaDate'] ?? $row->lodgement_date ?? '');
            $row->sheet_visa_lodged_display = VisaApplicationSheetPresenter::displayDate($row->sheet_visa_lodged);
            $row->sheet_trn = trim((string) ($workflowData['trn'] ?? $row->department_reference ?? ''));
            $row->sheet_open_requests = VisaApplicationSheetPresenter::openRequests($requestPayloads);
            $row->sheet_past_requests = VisaApplicationSheetPresenter::pastRequestCount($requestPayloads);
            $row->sheet_decision = VisaApplicationSheetPresenter::decision($workflowData, $row->decision_outcome ?? null);
            $row->sheet_alert = VisaApplicationSheetPresenter::alertSummary($alerts);
            $row->sheet_office = VisaApplicationSheetPresenter::assigneeDisplay($row->branch_name ?? null);
            $row->sheet_agent = VisaApplicationSheetPresenter::assigneeDisplay($row->assignee_name ?? null);
            $row->sheet_person_responsible_id = $responsibleId > 0 ? $responsibleId : '';
            $row->sheet_person_responsible = VisaApplicationSheetPresenter::assigneeDisplay($staffNames[$responsibleId] ?? '');
            $row->sheet_person_assisting = VisaApplicationSheetPresenter::assigneeDisplay($staffNames[$assistingId] ?? '');
            $row->sheet_follow_up = VisaApplicationSheetPresenter::isoDate($workflowData['followUp'] ?? $row->followup_date ?? '');
            $row->sheet_next_action = trim((string) ($workflowData['nextAction'] ?? ''));
        }
    }

    protected function applyVisaApplicationSheetFilters(QueryBuilder $query, Request $request, string $matterAlias): QueryBuilder
    {
        if ($request->filled('handling_office')) {
            if ($request->input('handling_office') === 'unassigned') {
                $query->whereNull("{$matterAlias}.office_id");
            } else {
                $query->where("{$matterAlias}.office_id", $request->input('handling_office'));
            }
        }
        if ($request->filled('migration_agent')) {
            if ($request->input('migration_agent') === 'unassigned') {
                $query->whereNull("{$matterAlias}.sel_migration_agent");
            } else {
                $query->where("{$matterAlias}.sel_migration_agent", $request->input('migration_agent'));
            }
        }
        if ($request->filled('person_responsible')) {
            if ($request->input('person_responsible') === 'unassigned') {
                $query->whereNull("{$matterAlias}.sel_person_responsible");
            } else {
                $query->where("{$matterAlias}.sel_person_responsible", $request->input('person_responsible'));
            }
        }
        if ($request->filled('person_assisting')) {
            if ($request->input('person_assisting') === 'unassigned') {
                $query->whereNull("{$matterAlias}.sel_person_assisting");
            } else {
                $query->where("{$matterAlias}.sel_person_assisting", $request->input('person_assisting'));
            }
        }

        $hasWorkflowJson = Schema::hasColumn('client_matters', 'visa_workflow_data');
        if ($hasWorkflowJson && $request->filled('visa_subclass')) {
            $subclass = (string) $request->input('visa_subclass');
            $titleCol = $matterAlias === 'latest_matter' ? 'latest_matter.matter_title' : 'm.title';
            $nickCol = $matterAlias === 'latest_matter' ? 'latest_matter.matter_nick' : 'm.nick_name';
            $query->where(function ($q) use ($matterAlias, $subclass, $titleCol, $nickCol) {
                $q->whereRaw("COALESCE({$matterAlias}.visa_workflow_data->>'sub', '') = ?", [$subclass])
                    ->orWhereRaw("LOWER(COALESCE({$titleCol}, '')) LIKE ?", ['%'.strtolower($subclass).'%'])
                    ->orWhereRaw("LOWER(COALESCE({$nickCol}, '')) LIKE ?", ['%'.strtolower($subclass).'%']);
            });
        }
        if ($hasWorkflowJson && $request->filled('nominating_state')) {
            $query->whereRaw("COALESCE({$matterAlias}.visa_workflow_data->>'state', '') = ?", [$request->input('nominating_state')]);
        }

        $chip = (string) $request->input('chip', '');
        $chipStages = VisaApplicationSheetPresenter::chipStages($chip);
        if ($chip === 'active') {
            $query->whereRaw("{$matterAlias}.matter_status = 1")
                ->whereRaw("LOWER(TRIM(COALESCE(ws.name, ''))) <> 'file closed'");
        }
        if ($chip === 'closed') {
            $query->where(function ($q) use ($matterAlias) {
                $q->whereRaw("{$matterAlias}.matter_status = 0")
                    ->orWhereRaw("LOWER(TRIM(COALESCE(ws.name, ''))) = 'file closed'");
            });
        }
        if ($chipStages !== [] && ! in_array($chip, ['active', 'closed'], true)) {
            $normalized = array_map(fn (string $stage) => strtolower($stage), $chipStages);
            $placeholders = implode(',', array_fill(0, count($normalized), '?'));
            $query->whereRaw('LOWER(TRIM(COALESCE(ws.name, \'\'))) IN ('.$placeholders.')', $normalized);
        }
        if (in_array($chip, ['rfi', 'action'], true)) {
            $query->whereRaw("{$matterAlias}.matter_status = 1")
                ->whereRaw("LOWER(TRIM(COALESCE(ws.name, ''))) <> 'file closed'");
        }
        if ($chip === 'rfi' && Schema::hasTable('visa_workflow_requests')) {
            $matterIdCol = $matterAlias === 'latest_matter' ? 'latest_matter.matter_id' : 'cm.id';
            $query->whereExists(function ($sub) use ($matterIdCol) {
                $sub->select(DB::raw('1'))
                    ->from('visa_workflow_requests')
                    ->whereColumn('visa_workflow_requests.client_matter_id', $matterIdCol)
                    ->where('visa_workflow_requests.status', 'Open');
            });
        }
        if ($chip === 'action') {
            $matterIdCol = $matterAlias === 'latest_matter' ? 'latest_matter.matter_id' : 'cm.id';
            $query->where(function ($q) use ($matterAlias, $matterIdCol, $hasWorkflowJson) {
                if (Schema::hasTable('visa_workflow_requests')) {
                    $q->orWhereExists(function ($sub) use ($matterIdCol) {
                        $sub->select(DB::raw('1'))
                            ->from('visa_workflow_requests')
                            ->whereColumn('visa_workflow_requests.client_matter_id', $matterIdCol)
                            ->where('visa_workflow_requests.status', 'Open');
                    });
                }
                if ($hasWorkflowJson) {
                    $today = Carbon::today()->toDateString();
                    $q->orWhereRaw("NULLIF({$matterAlias}.visa_workflow_data->>'followUp', '') <= ?", [$today])
                        ->orWhereRaw("NULLIF({$matterAlias}.visa_workflow_data->>'lodgeBy', '') <= ?", [Carbon::today()->addDays(60)->toDateString()])
                        ->orWhereRaw("NULLIF({$matterAlias}.visa_workflow_data->>'nomDue', '') <= ?", [Carbon::today()->addDays(30)->toDateString()]);
                }
            });
        }

        return $query;
    }

    /**
     * @return array<string, int>
     */
    protected function visaApplicationSheetChipCounts(Request $request, string $tab, array $config, string $visaType): array
    {
        $counts = array_fill_keys(array_keys(VisaApplicationSheetPresenter::chips()), 0);
        $countRequest = $this->visaApplicationSheetRequestWithoutChip($request);

        if ($tab === 'checklist') {
            $countRequest->merge(['page' => 1, 'per_page' => 10000]);
            $rows = $this->buildChecklistTabWithLeads($countRequest, $config, 10000, $visaType)->getCollection();
            $this->attachVisaApplicationSheetRows($rows);
            foreach (array_keys($counts) as $chip) {
                $counts[$chip] = $rows->filter(fn ($row) => $this->visaApplicationSheetRowMatchesChip($row, $chip))->count();
            }

            return $counts;
        }

        $baseQuery = $this->applyFilters($this->buildBaseQuery($countRequest, $tab, $config), $countRequest, $config);
        foreach (array_keys($counts) as $chip) {
            $chipRequest = $countRequest->duplicate();
            $chipRequest->merge(['chip' => $chip]);
            $chipQuery = clone $baseQuery;
            $counts[$chip] = $this->applyVisaApplicationSheetFilters($chipQuery, $chipRequest, 'latest_matter')->count();
        }

        return $counts;
    }

    protected function visaApplicationSheetRequestWithoutChip(Request $request): Request
    {
        $query = $request->query();
        unset($query['chip']);
        $countRequest = $request->duplicate($query);
        $countRequest->query->remove('chip');
        $countRequest->request->remove('chip');

        return $countRequest;
    }

    protected function visaApplicationSheetRowMatchesChip(object $row, string $chip): bool
    {
        $stage = strtolower(trim((string) ($row->application_stage ?? '')));
        $closed = (int) ($row->matter_status ?? 1) === 0 || $stage === 'file closed';
        $stageChips = array_map('strtolower', VisaApplicationSheetPresenter::chipStages($chip));

        return match ($chip) {
            'active' => ! $closed,
            'closed' => $closed,
            'rfi' => ! $closed && count($row->sheet_open_requests ?? []) > 0,
            'action' => ! $closed && $this->visaApplicationSheetRowNeedsAction($row),
            default => in_array($stage, $stageChips, true),
        };
    }

    protected function visaApplicationSheetRowNeedsAction(object $row): bool
    {
        if (count($row->sheet_open_requests ?? []) > 0) {
            return true;
        }

        $today = Carbon::today()->toDateString();
        $followUp = VisaApplicationSheetPresenter::isoDate($row->sheet_follow_up ?? '');
        $lodgeBy = VisaApplicationSheetPresenter::isoDate($row->sheet_lodge_by ?? '');
        $workflowData = is_array($row->visa_workflow_data ?? null)
            ? $row->visa_workflow_data
            : (json_decode((string) ($row->visa_workflow_data ?? ''), true) ?: []);
        $nomDue = VisaApplicationSheetPresenter::isoDate($workflowData['nomDue'] ?? '');

        return ($followUp !== '' && $followUp <= $today)
            || ($lodgeBy !== '' && $lodgeBy <= Carbon::today()->addDays(60)->toDateString())
            || ($nomDue !== '' && $nomDue <= Carbon::today()->addDays(30)->toDateString());
    }

    protected function applyVisaApplicationSheetSort(QueryBuilder $query, string $sortBy): void
    {
        $hasWorkflowJson = Schema::hasColumn('client_matters', 'visa_workflow_data');
        switch ($sortBy) {
            case 'name':
                $query->orderBy('admins.last_name')->orderBy('admins.first_name');
                break;
            case 'stage':
                $query->orderBy('ws.name');
                break;
            case 'lodge':
                if ($hasWorkflowJson) {
                    $query->orderByRaw("NULLIF(latest_matter.visa_workflow_data->>'lodgeBy', '') ASC NULLS LAST");
                }
                break;
            case 'lodged':
                if ($hasWorkflowJson) {
                    $query->orderByRaw("NULLIF(latest_matter.visa_workflow_data->>'visaDate', '') ASC NULLS LAST");
                } else {
                    $query->orderByRaw('latest_matter.lodgement_date ASC NULLS LAST');
                }
                break;
            case 'follow':
                if ($hasWorkflowJson) {
                    $query->orderByRaw("NULLIF(latest_matter.visa_workflow_data->>'followUp', '') ASC NULLS LAST");
                }
                break;
            case 'urgent':
            default:
                if ($hasWorkflowJson) {
                    $query->orderByRaw("LEAST(
                        COALESCE(NULLIF(latest_matter.visa_workflow_data->>'followUp', ''), '9999-12-31'),
                        COALESCE(NULLIF(latest_matter.visa_workflow_data->>'lodgeBy', ''), '9999-12-31'),
                        COALESCE(NULLIF(latest_matter.visa_workflow_data->>'nomDue', ''), '9999-12-31')
                    ) ASC");
                }
                break;
        }
    }

    /**
     * @return Collection<int, Staff>
     */
    protected function visaApplicationSheetStaff(string $column)
    {
        $ids = DB::table('client_matters')->whereNotNull($column)->distinct()->pluck($column)->filter()->values();

        return Staff::query()
            ->where('status', 1)
            ->whereIn('id', $ids)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name']);
    }

    protected function visaApplicationSheetHasExclusiveFilters(Request $request): bool
    {
        foreach (['handling_office', 'migration_agent', 'person_responsible', 'person_assisting', 'visa_subclass', 'nominating_state'] as $key) {
            if ($request->filled($key)) {
                return true;
            }
        }
        if ($request->filled('chip') && $request->input('chip') !== 'active') {
            return true;
        }

        return false;
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return Collection<int, object>
     */
    protected function sortVisaApplicationChecklistCollection(Collection $rows, string $sortBy): Collection
    {
        return $rows->sort(function ($left, $right) use ($sortBy) {
            $leftData = is_array($left->visa_workflow_data ?? null)
                ? $left->visa_workflow_data
                : (json_decode((string) ($left->visa_workflow_data ?? ''), true) ?: []);
            $rightData = is_array($right->visa_workflow_data ?? null)
                ? $right->visa_workflow_data
                : (json_decode((string) ($right->visa_workflow_data ?? ''), true) ?: []);

            $valueFor = function ($row, array $data) use ($sortBy): string {
                return match ($sortBy) {
                    'name' => strtolower(trim(($row->last_name ?? '').' '.($row->first_name ?? ''))),
                    'stage' => strtolower((string) ($row->application_stage ?? '')),
                    'lodge' => (string) ($data['lodgeBy'] ?? '9999-12-31'),
                    'lodged' => (string) ($data['visaDate'] ?? $row->lodgement_date ?? '9999-12-31'),
                    'follow' => (string) ($data['followUp'] ?? '9999-12-31'),
                    default => min(
                        (string) ($data['followUp'] ?? '9999-12-31'),
                        (string) ($data['lodgeBy'] ?? '9999-12-31'),
                        (string) ($data['nomDue'] ?? '9999-12-31')
                    ),
                };
            };

            return $valueFor($left, $leftData) <=> $valueFor($right, $rightData);
        })->values();
    }
}
