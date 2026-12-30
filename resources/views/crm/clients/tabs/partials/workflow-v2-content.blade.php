@php
    $wfShowHeader = $wfShowHeader ?? true;
    $wfShowToolbar = $wfShowToolbar ?? true;
    $wfShowHeaderAdvance = $wfShowHeaderAdvance ?? false;
    $wfShowFooterAdvance = $wfShowFooterAdvance ?? true;
    $wfShowPortalIdentity = $wfShowPortalIdentity ?? false;
    $wfChecklistInteractive = $wfChecklistInteractive ?? false;
    $wfShowPortalMapping = $wfShowPortalMapping ?? false;
    $wfShowStageDisplayMeta = $wfShowStageDisplayMeta ?? true;
    $wfShowStaffStageTools = $wfShowStaffStageTools ?? true;
    $wfShowActivityOrigins = $wfShowActivityOrigins ?? false;
    $wfShowEoiLayout = $wfShowEoiLayout ?? false;
    $wfShowVisaLayout = $wfShowVisaLayout ?? false;
    $wfShowHtmlLayout = !empty($wfShowEoiLayout) || !empty($wfShowVisaLayout);
    $eoiWorkflowAlerts = $eoiWorkflowAlerts ?? [];
    $visaWorkflowAlerts = $visaWorkflowAlerts ?? [];
    $workflowAlerts = !empty($wfShowVisaLayout) ? $visaWorkflowAlerts : $eoiWorkflowAlerts;
    $eoiWorkflowPanel = $eoiWorkflowPanel ?? [];
    $visaWorkflowPanel = $visaWorkflowPanel ?? [];
    $eoiStageFields = (!empty($wfShowEoiLayout) && !empty($viewStageName))
        ? ($eoiWorkflowPanel['fields_by_stage'][$viewStageName] ?? [])
        : [];
    $visaStageFields = (!empty($wfShowVisaLayout) && !empty($viewStageName))
        ? ($visaWorkflowPanel['fields_by_stage'][$viewStageName] ?? [])
        : [];
    $visaSummary = $visaWorkflowPanel['summary'] ?? [];
    $visaOfficers = $visaWorkflowPanel['officers'] ?? [];
    $visaRequests = $visaWorkflowPanel['requests'] ?? [];
    $visaRequestTypes = $visaWorkflowPanel['request_types'] ?? [];
    $visaRequestCheckLabels = $visaWorkflowPanel['request_checks'] ?? [];
    $visaRequestExtensions = $visaWorkflowPanel['request_extensions'] ?? [];
    $visaRequestSources = $visaWorkflowPanel['request_sources'] ?? [];
    $visaViewRequestSource = (!empty($wfShowVisaLayout) && !empty($viewStageName))
        ? ($visaRequestSources[$viewStageName] ?? null)
        : null;
    $visaMineRequests = array_values(array_filter($visaRequests, fn ($row) => (string) ($row['stage_name'] ?? '') === (string) ($viewStageName ?? '')));
    $visaOtherRequests = array_values(array_filter($visaRequests, fn ($row) => (string) ($row['stage_name'] ?? '') !== (string) ($viewStageName ?? '')));
    $visaOpenRequestCount = (int) ($visaWorkflowPanel['open_request_count'] ?? 0);
    $portalMapping = $portalMapping ?? null;
    $wfAdvanceButtonId = $wfAdvanceButtonId ?? 'workflow-tab-proceed-to-next-stage';
    $wfBackButtonId = $wfBackButtonId ?? 'workflow-tab-back-to-previous-stage';
    $wfReopenButtonId = $wfReopenButtonId ?? 'workflow-tab-reopen';
    $wfChangeWorkflowButtonId = $wfChangeWorkflowButtonId ?? 'workflow-tab-change-workflow';
    $wfDiscontinueButtonId = $wfDiscontinueButtonId ?? 'workflow-tab-discontinue';
    $currentStageOutstanding = $currentStageOutstanding ?? $outstandingRequired ?? 0;
    $wfViewIsCurrent = $viewStageId && $currentStageId && (int) $viewStageId === (int) $currentStageId;
    $wfViewIsPrevious = false;
    if ($viewStageId && $currentStageId && !$wfViewIsCurrent) {
        $wfViewStageRow = $allStages->firstWhere('id', $viewStageId);
        $wfCurrentStageRow = $allStages->firstWhere('id', $currentStageId);
        if ($wfViewStageRow && $wfCurrentStageRow) {
            $wfViewSort = $wfViewStageRow->sort_order ?? $wfViewStageRow->id;
            $wfCurrentSort = $wfCurrentStageRow->sort_order ?? $wfCurrentStageRow->id;
            $wfViewIsPrevious = $wfViewSort < $wfCurrentSort;
        }
    }
    $visaRequestBlocksAdvance = !empty($wfShowVisaLayout)
        && $wfViewIsCurrent
        && $visaViewRequestSource
        && $visaOpenRequestCount > 0;
    $wfAdvanceDisabled = !empty($nextBtnDisabled)
        || ($wfChecklistInteractive && (int) $currentStageOutstanding > 0)
        || (!empty($visaRequestBlocksAdvance) && $wfChecklistInteractive);
@endphp

@if($matter)
    @if($wfShowHeader)
        @php
            $wfMatterNameLen = mb_strlen(trim((string) ($matterName ?? '')));
            $wfTitleSizeClass = $wfMatterNameLen > 50
                ? 'is-xlong'
                : ($wfMatterNameLen > 35 ? 'is-long' : ($wfMatterNameLen > 22 ? 'is-medium' : ''));
        @endphp
        <div class="workflow-v2-header">
            @if($wfShowPortalIdentity)
                <div class="workflow-v2-portal-identity">
                    @icon('fa-globe')
                    <span class="workflow-v2-portal-identity-label">Client Portal Access</span>
                </div>
            @endif
            <h2 class="workflow-v2-case-title {{ $wfTitleSizeClass }}">
                {{ $matterName }}
                <span class="workflow-v2-case-sep" aria-hidden="true">&middot;</span>
                {{ $matterNumber }}
            </h2>

            <div class="workflow-v2-header-meta">
                <div class="workflow-v2-meta-item">
                    <span class="workflow-v2-meta-label">Client</span>
                    <span class="workflow-v2-meta-value">{{ $clientDisplayName }}</span>
                </div>
                @if($marnNumber)
                    <div class="workflow-v2-meta-item">
                        <span class="workflow-v2-meta-label">RMA / MARN</span>
                        <span class="workflow-v2-meta-value">{{ $marnNumber }}</span>
                    </div>
                @endif
                <div class="workflow-v2-meta-item">
                    <span class="workflow-v2-meta-label">Current stage</span>
                    <span class="workflow-v2-meta-value">{{ $currentStageName ?? 'N/A' }}</span>
                </div>
            </div>

            <div class="workflow-v2-header-progress">
                <div class="workflow-v2-progress-top">
                    <span class="workflow-v2-progress-label">File Progress</span>
                    <span class="workflow-v2-progress-value">{{ $progressPercentage }}%</span>
                </div>
                <div class="workflow-v2-progress-bar">
                    <div class="workflow-v2-progress-bar-fill" style="width: {{ $progressPercentage }}%;"></div>
                </div>

                @if($wfShowToolbar)
                    <div class="workflow-v2-header-actions">
                        @if($isDiscontinued)
                            @if($canReopen)
                                <button type="button"
                                    class="workflow-v2-header-icon-btn workflow-v2-header-icon-btn--primary matter-detail-reopen-btn"
                                    id="{{ $wfReopenButtonId }}"
                                    data-matter-id="{{ $matter->id }}"
                                    data-tooltip="Reopen Matter"
                                    title="Reopen Matter"
                                    aria-label="Reopen Matter">
                                    <svg class="lucide icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/></svg>
                                </button>
                            @endif
                        @else
                            <button type="button"
                                class="workflow-v2-header-icon-btn"
                                id="{{ $wfBackButtonId }}"
                                data-matter-id="{{ $matter->id }}"
                                data-tooltip="Back to Previous Stage"
                                title="Back to Previous Stage"
                                aria-label="Back to Previous Stage"
                                {{ $isFirstStage ? 'disabled' : '' }}>
                                <svg class="lucide icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                            </button>
                            @if($wfShowHeaderAdvance)
                                <button type="button"
                                    class="workflow-v2-header-icon-btn workflow-v2-header-icon-btn--primary js-workflow-advance-btn"
                                    id="{{ $wfShowFooterAdvance ? $wfAdvanceButtonId . '-header' : $wfAdvanceButtonId }}"
                                    data-matter-id="{{ $matter->id }}"
                                    data-next-stage-name="{{ $nextStageName ?? '' }}"
                                    data-current-stage-name="{{ $currentStageName ?? '' }}"
                                    data-tooltip="Proceed to Next Stage"
                                    title="Proceed to Next Stage"
                                    aria-label="Proceed to Next Stage"
                                    {{ $wfAdvanceDisabled ? 'disabled' : '' }}>
                                    <svg class="lucide icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                                </button>
                            @endif
                            @if($canDiscontinue)
                                <button type="button"
                                    class="workflow-v2-header-icon-btn workflow-v2-header-icon-btn--danger"
                                    id="{{ $wfDiscontinueButtonId }}"
                                    data-matter-id="{{ $matter->id }}"
                                    data-tooltip="Discontinue"
                                    title="Discontinue"
                                    aria-label="Discontinue">
                                    <svg class="lucide icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m4.9 4.9 14.2 14.2"/></svg>
                                </button>
                            @endif
                        @endif
                        <button type="button"
                            class="workflow-v2-header-icon-btn"
                            id="{{ $wfChangeWorkflowButtonId }}"
                            data-matter-id="{{ $matter->id }}"
                            data-current-workflow-id="{{ $matter->workflow_id ?? '' }}"
                            data-tooltip="Change Workflow"
                            title="Change Workflow"
                            aria-label="Change Workflow">
                            <svg class="lucide icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/></svg>
                        </button>
                        @if(!$isDiscontinued)
                            @php
                                $wfDeadlineYmd = $matter->deadline
                                    ? \Carbon\Carbon::parse($matter->deadline)->format('Y-m-d')
                                    : '';
                                $wfDeadlineDisplay = $matter->deadline
                                    ? \Carbon\Carbon::parse($matter->deadline)->format('d/m/Y')
                                    : '';
                            @endphp
                            <div class="workflow-v2-header-deadline-control {{ $wfDeadlineYmd ? 'has-deadline' : '' }}">
                                <button type="button"
                                    class="workflow-v2-header-icon-btn {{ $wfDeadlineYmd ? 'workflow-v2-header-icon-btn--deadline-active' : '' }}"
                                    id="workflow-set-deadline"
                                    data-matter-id="{{ $matter->id }}"
                                    data-current-deadline="{{ $wfDeadlineYmd }}"
                                    @if(!$wfDeadlineDisplay)
                                        data-tooltip="Set Deadline"
                                        title="Set Deadline"
                                    @endif
                                    aria-label="{{ $wfDeadlineDisplay ? 'Deadline: ' . $wfDeadlineDisplay . '. Click to change.' : 'Set Deadline' }}">
                                    <svg class="lucide icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/></svg>
                                </button>
                                @if($wfDeadlineDisplay)
                                    <span class="workflow-v2-header-deadline-display"
                                        id="workflow-deadline-display"
                                        aria-hidden="true">{{ $wfDeadlineDisplay }}</span>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endif

    @if(!empty($wfShowVisaLayout))
        <section class="workflow-v2-visa-sum" id="workflow-v2-visa-summary" aria-label="Visa summary">
            <div>
                <span class="workflow-v2-visa-sum-label">Visa</span>
                <b>{{ $visaSummary['visa'] ?? 'Not set' }}</b>
            </div>
            <div>
                <span class="workflow-v2-visa-sum-label">State nomination</span>
                <b>{{ $visaSummary['nomination'] ?? 'Not set' }}</b>
            </div>
            <div>
                <span class="workflow-v2-visa-sum-label">Lodge visa by</span>
                <b>{{ $visaSummary['lodge_by'] ?? 'Not set' }}</b>
            </div>
            <div>
                <span class="workflow-v2-visa-sum-label">Visa lodged</span>
                <b>{{ $visaSummary['visa_lodged'] ?? 'Not set' }}</b>
            </div>
            <div>
                <span class="workflow-v2-visa-sum-label">Follow-up</span>
                <b>{{ $visaSummary['follow_up'] ?? 'Not set' }}</b>
            </div>
            <div>
                <span class="workflow-v2-visa-sum-label">Open requests</span>
                <b>{{ $visaSummary['open_requests'] ?? '0' }}</b>
            </div>
            <label class="workflow-v2-visa-owner" for="workflow-v2-visa-owner">Person responsible
                <select id="workflow-v2-visa-owner" class="js-visa-workflow-owner" {{ empty($wfChecklistInteractive) ? 'disabled' : '' }}>
                    <option value="">Unassigned</option>
                    @foreach($visaOfficers as $officer)
                        <option value="{{ $officer['id'] }}" @selected((string) ($visaSummary['person_responsible_id'] ?? '') === (string) $officer['id'])>{{ $officer['name'] }}</option>
                    @endforeach
                </select>
            </label>
        </section>
    @endif

    @if(!empty($wfShowHtmlLayout))
        <section class="workflow-v2-alerts" id="workflow-v2-eoi-alerts" aria-label="Alerts">
            <h3 class="workflow-v2-alerts-title">Alerts</h3>
            @if(count($workflowAlerts) === 0)
                <p class="workflow-v2-alerts-empty">No alerts.</p>
            @else
                @foreach($workflowAlerts as $workflowAlert)
                    @php
                        $workflowAlertSeverity = (int) ($workflowAlert['severity'] ?? 1);
                    @endphp
                    <p class="workflow-v2-alert-row">
                        <span class="workflow-v2-alert-pill is-{{ \App\Support\EoiRoiWorkflowStages::alertSeverityClass($workflowAlertSeverity) }}">
                            {{ \App\Support\EoiRoiWorkflowStages::alertSeverityLabel($workflowAlertSeverity) }}
                        </span>
                        <span>{{ $workflowAlert['text'] ?? '' }}</span>
                    </p>
                @endforeach
            @endif
        </section>
    @endif

    @if($allStages->count() > 0)
        <div class="workflow-v2-body {{ !empty($wfShowHtmlLayout) ? 'is-eoi-layout' : '' }}" id="workflow-v2-body"
            data-current-stage-id="{{ $currentStageId ?? '' }}"
            data-total-stages="{{ $totalStages }}"
            data-matter-id="{{ $matter->id }}"
            data-checklist-interactive="{{ $wfChecklistInteractive ? '1' : '0' }}"
            data-eoi-layout="{{ !empty($wfShowEoiLayout) ? '1' : '0' }}"
            data-visa-layout="{{ !empty($wfShowVisaLayout) ? '1' : '0' }}">
            <aside class="workflow-v2-stages">
                @if(empty($wfShowHtmlLayout))
                    <h3 class="workflow-v2-stages-title">Case Stages</h3>
                @endif
                <ul class="workflow-v2-stages-list" id="workflow-v2-stages-list">
                    @php $wfLastStageGroup = null; @endphp
                    @foreach($allStages as $stageIndex => $stage)
                        @if(!empty($wfShowHtmlLayout))
                            @php
                                $wfStageGroup = !empty($wfShowVisaLayout)
                                    ? \App\Support\VisaApplicationWorkflowStages::groupHeading($stage->name)
                                    : \App\Support\EoiRoiWorkflowStages::groupHeading($stage->name);
                            @endphp
                            @if($wfStageGroup && $wfStageGroup !== $wfLastStageGroup)
                                <li class="workflow-v2-stage-group" role="presentation">{{ $wfStageGroup }}</li>
                                @php $wfLastStageGroup = $wfStageGroup; @endphp
                            @endif
                        @endif
                        @php
                            $wfIsCurrent = ($currentStageId && $currentStageId == $stage->id);
                            $wfIsViewing = ($viewStageId && $viewStageId == $stage->id);
                            $stageSort = $stage->sort_order ?? $stage->id;
                            $currentStageRowForList = $allStages->firstWhere('id', $currentStageId);
                            $currentStageSortForList = $currentStageRowForList
                                ? ($currentStageRowForList->sort_order ?? $currentStageRowForList->id)
                                : null;
                            $wfIsCompleted = ($currentStageId && $currentStageSortForList !== null && $stageSort < $currentStageSortForList);
                            $wfIsFuture = !$wfIsCurrent && !$wfIsCompleted;
                            $wfIsProtected = \App\Support\WorkflowV2Display::stageIsProtected($stage);
                            $wfShowLockIcon = $wfChecklistInteractive
                                ? $wfIsFuture
                                : ($wfIsProtected && !$wfIsCurrent && !$wfIsCompleted);
                            $wfStageClickable = !$wfChecklistInteractive || !$wfIsFuture;
                            $itemClass = trim(
                                ($wfIsCurrent ? 'is-active ' : '')
                                . ($wfIsCompleted ? 'is-completed ' : '')
                                . ($wfIsFuture ? 'is-future ' : '')
                                . ($wfIsViewing ? 'is-viewing ' : '')
                                . ($wfStageClickable ? 'is-clickable' : 'is-locked')
                            );
                        @endphp
                        <li class="workflow-v2-stage-item {{ $itemClass }}"
                            @if($wfStageClickable) role="button" tabindex="0" @else role="presentation" aria-disabled="true" @endif
                            data-stage-id="{{ $stage->id }}"
                            data-stage-index="{{ $stageIndex + 1 }}"
                            data-stage-status="{{ $wfIsCurrent ? 'current' : ($wfIsCompleted ? 'completed' : 'future') }}"
                            aria-label="{{ $wfStageClickable ? 'View stage' : 'Locked stage' }} {{ $stageIndex + 1 }}: {{ $stage->name }}"
                            aria-current="{{ $wfIsViewing ? 'step' : 'false' }}">
                            <span class="workflow-v2-stage-num">{{ $stageIndex + 1 }}</span>
                            <span class="workflow-v2-stage-name">{{ $stage->name }}</span>
                            @if(!empty($wfShowVisaLayout))
                                @php
                                    $visaStageRequestCount = count(array_filter($visaRequests, fn ($row) => (string) ($row['stage_name'] ?? '') === (string) $stage->name));
                                    $visaStageHasOpenRequest = collect($visaRequests)->contains(fn ($row) => (string) ($row['stage_name'] ?? '') === (string) $stage->name && ($row['status'] ?? '') === 'Open');
                                    $visaStageAcceptsRequest = isset($visaRequestSources[$stage->name]);
                                @endphp
                                @if($visaStageRequestCount > 0)
                                    <span class="workflow-v2-visa-rfi-pill {{ $visaStageHasOpenRequest ? 'is-open' : '' }}">RFI {{ $visaStageRequestCount }}</span>
                                @elseif($visaStageAcceptsRequest)
                                    <span class="workflow-v2-visa-rfi-pill">RFI</span>
                                @endif
                            @endif
                            @if($wfIsCompleted)
                                <span class="workflow-v2-stage-lock" title="Completed" aria-hidden="true">
                                    <svg class="lucide icon workflow-v2-stage-lock-icon" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                                </span>
                            @elseif($wfShowLockIcon)
                                <span class="workflow-v2-stage-lock" title="{{ $wfIsProtected ? 'Protected stage' : 'Locked stage' }}" aria-hidden="true">
                                    <svg class="lucide icon workflow-v2-stage-lock-icon" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </aside>

            @if(!empty($wfShowHtmlLayout))
            <div class="workflow-v2-eoi-main">
            @endif
            <main class="workflow-v2-panel" id="workflow-v2-panel" data-view-stage-id="{{ $viewStageId ?? '' }}">
                @if(empty($wfShowHtmlLayout))
                <div class="workflow-v2-panel-eyebrow" id="workflow-v2-panel-eyebrow">
                    Stage {{ $viewStageIndex }} of {{ $totalStages }}
                </div>
                @endif
                <div class="workflow-v2-eoi-title-row">
                    <h2 class="workflow-v2-panel-title" id="workflow-v2-panel-title">
                        @if(!empty($wfShowHtmlLayout))
                            {{ $viewStageIndex }}. {{ $viewStageName ?? 'N/A' }}
                        @else
                            {{ $viewStageName ?? 'N/A' }}
                        @endif
                    </h2>
                    @if(!empty($wfShowHtmlLayout) && $stageDisplay && !empty($stageDisplay['pending_from']))
                        <span class="workflow-v2-eoi-pending-pill">Pending from: <span id="workflow-v2-pending-from">{{ $stageDisplay['pending_from'] }}</span></span>
                    @endif
                </div>

                @if(!empty($wfShowPortalMapping))
                    @php
                        $wfPortalMapTag = $portalMapping['tag'] ?? 'bansal';
                        $wfPortalMapSilent = !empty($portalMapping['silent']);
                        $wfPortalMapHasNotif = !$wfPortalMapSilent && !empty($portalMapping['notif_title']);
                        $wfPortalMapTasks = $portalMapping['tasks'] ?? [];
                    @endphp
                    <div id="workflow-v2-portal-mapping"
                        class="workflow-v2-portal-mapping"
                        style="{{ empty($portalMapping) ? 'display:none;' : '' }}">
                        <div class="workflow-v2-portal-map-arrow">
                            <span class="workflow-v2-portal-map-box is-crm" data-portal-map="crm">CRM {{ $viewStageIndex }}</span>
                            <span class="workflow-v2-portal-map-arr" aria-hidden="true">&rarr;</span>
                            <span class="workflow-v2-portal-map-box is-cli" data-portal-map="cli">{{ $portalMapping['client_label'] ?? '' }}</span>
                            <span class="workflow-v2-portal-map-chip is-{{ $wfPortalMapTag }}" data-portal-map="chip">{{ $portalMapping['tag_label'] ?? '' }}</span>
                            @if($wfPortalMapSilent)
                                <span class="workflow-v2-portal-map-silent" data-portal-map="silent">Silent</span>
                            @else
                                <span class="workflow-v2-portal-map-silent" data-portal-map="silent" hidden>Silent</span>
                            @endif
                        </div>
                        <dl class="workflow-v2-portal-map-kv">
                            <dt>Client progress</dt>
                            <dd><strong data-portal-map="pct">{{ (int) ($portalMapping['pct'] ?? 0) }}%</strong></dd>
                            <dt>Push notification</dt>
                            <dd>
                                <div class="workflow-v2-portal-map-notif {{ $wfPortalMapHasNotif ? '' : 'is-none' }}" data-portal-map="notif">
                                    @if($wfPortalMapHasNotif)
                                        <b>{{ $portalMapping['notif_title'] }}</b>{{ $portalMapping['notif_body'] ?? '' }}
                                    @else
                                        No notification — silent stage. The client app updates progress quietly or not at all.
                                    @endif
                                </div>
                            </dd>
                            <dt>Client tasks created</dt>
                            <dd class="workflow-v2-portal-map-tasks" data-portal-map="tasks">
                                @if(count($wfPortalMapTasks) > 0)
                                    @foreach($wfPortalMapTasks as $wfPortalTask)
                                        <span class="workflow-v2-portal-task-pill is-{{ $wfPortalTask['task_type'] ?? 'upload' }}">{{ $wfPortalTask['name'] }}</span>
                                    @endforeach
                                @else
                                    <span class="workflow-v2-portal-map-tasks-empty">None — nothing is required from the client at this stage.</span>
                                @endif
                            </dd>
                            <dt>App behaviour</dt>
                            <dd data-portal-map="app-note">{{ $portalMapping['app_note'] ?? '' }}</dd>
                        </dl>
                        <p class="workflow-v2-portal-map-rule">
                            <strong>Transition rule:</strong>
                            <span data-portal-map="rule">{{ $portalMapping['rule'] ?? '' }}</span>
                        </p>
                    </div>
                @endif

                @if(!empty($wfShowStageDisplayMeta))
                @if(empty($wfShowHtmlLayout))
                <div id="workflow-v2-panel-badges" class="workflow-v2-badges"
                    style="{{ ($stageDisplay && !empty($stageDisplay['pending_from'])) ? '' : 'display:none;' }}">
                    @if($stageDisplay && !empty($stageDisplay['pending_from']))
                        <span class="workflow-v2-badge pending">
                            @icon('fa-hourglass-half') Pending from: <span id="workflow-v2-pending-from">{{ $stageDisplay['pending_from'] }}</span>
                        </span>
                    @endif
                </div>
                @endif

                <div id="workflow-v2-panel-completion-rule" class="workflow-v2-completion-rule {{ !empty($wfShowHtmlLayout) ? 'is-eoi-rule' : '' }}"
                    style="{{ ($stageDisplay && !empty($stageDisplay['completion_rule'])) ? '' : 'display:none;' }}">
                    @if($stageDisplay && !empty($stageDisplay['completion_rule']))
                        @if(empty($wfShowHtmlLayout))
                            <strong>Completion rule:</strong>
                        @endif
                        <span id="workflow-v2-completion-rule-text">{{ $stageDisplay['completion_rule'] }}</span>
                    @endif
                </div>
                @endif

                @if(!empty($wfShowVisaLayout))
                <div id="workflow-v2-visa-requests-current">
                    @if($visaViewRequestSource && $wfViewIsCurrent && $wfChecklistInteractive)
                        <div class="workflow-v2-eoi-warn workflow-v2-visa-rfi-prompt">
                            <span>
                                <b>Has the {{ $visaViewRequestSource === 'State / territory' ? 'state' : 'Department' }} asked for more information?</b><br>
                                Record it here. The file stays at this stage until the response is submitted.
                            </span>
                            <button type="button" id="workflow-v2-visa-add-request">Request for further information received</button>
                        </div>
                    @endif
                    @foreach($visaMineRequests as $visaRequest)
                        @include('crm.clients.tabs.partials.workflow-v2-visa-request-card', [
                            'visaRequest' => $visaRequest,
                            'visaRequestCanEdit' => $wfChecklistInteractive && $wfViewIsCurrent,
                            'visaRequestTypes' => $visaRequestTypes,
                            'visaRequestCheckLabels' => $visaRequestCheckLabels,
                            'visaRequestExtensions' => $visaRequestExtensions,
                        ])
                    @endforeach
                </div>
                <div id="workflow-v2-visa-fields" class="workflow-v2-eoi-fields">
                    @if(count($visaStageFields) > 0)
                        <div class="workflow-v2-eoi-field-grid">
                            @foreach($visaStageFields as $visaField)
                                <label class="workflow-v2-eoi-field">
                                    <span>{{ $visaField['label'] ?? '' }}</span>
                                    @if(($visaField['type'] ?? '') === 'select')
                                        <select class="js-visa-workflow-field"
                                            data-field-key="{{ $visaField['key'] ?? '' }}"
                                            {{ (!$wfChecklistInteractive || !$wfViewIsCurrent) ? 'disabled' : '' }}>
                                            <option value="">Select…</option>
                                            @foreach(($visaField['options'] ?? []) as $optionValue => $optionLabel)
                                                @php
                                                    $optValue = is_int($optionValue) ? $optionLabel : $optionValue;
                                                @endphp
                                                <option value="{{ $optValue }}" @selected((string) ($visaField['value'] ?? '') === (string) $optValue)>{{ $optionLabel }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <input class="js-visa-workflow-field"
                                            type="{{ $visaField['type'] ?? 'text' }}"
                                            value="{{ $visaField['value'] ?? '' }}"
                                            data-field-key="{{ $visaField['key'] ?? '' }}"
                                            {{ (!$wfChecklistInteractive || !$wfViewIsCurrent) ? 'disabled' : '' }}>
                                    @endif
                                </label>
                            @endforeach
                        </div>
                    @endif
                </div>
                @endif

                @if(!empty($wfShowEoiLayout))
                <div id="workflow-v2-eoi-fields" class="workflow-v2-eoi-fields">
                    @php
                        $eoiFieldNotices = array_values(array_filter($eoiStageFields, fn ($field) => ($field['kind'] ?? '') === 'notice'));
                        $eoiFieldInputs = array_values(array_filter($eoiStageFields, fn ($field) => ($field['kind'] ?? '') === 'field'));
                    @endphp
                    @if(count($eoiFieldNotices) > 0)
                        <p class="workflow-v2-eoi-warn">
                            @foreach($eoiFieldNotices as $notice)
                                {{ $notice['text'] ?? '' }}<br>
                            @endforeach
                        </p>
                    @endif
                    @if(count($eoiFieldInputs) > 0)
                        <div class="workflow-v2-eoi-field-grid">
                            @foreach($eoiFieldInputs as $eoiField)
                                <label class="workflow-v2-eoi-field">
                                    <span>{{ $eoiField['label'] ?? '' }}</span>
                                    @if(($eoiField['type'] ?? '') === 'select')
                                        <select class="js-eoi-workflow-field"
                                            data-field-key="{{ $eoiField['key'] ?? '' }}"
                                            data-eoi-id="{{ $eoiField['eoi_id'] ?? '' }}"
                                            {{ (!$wfChecklistInteractive || !$wfViewIsCurrent) ? 'disabled' : '' }}>
                                            <option value="">Select…</option>
                                            @foreach(($eoiField['options'] ?? []) as $optionValue => $optionLabel)
                                                @php
                                                    $optValue = is_int($optionValue) ? $optionLabel : $optionValue;
                                                @endphp
                                                <option value="{{ $optValue }}" @selected((string) ($eoiField['value'] ?? '') === (string) $optValue)>{{ $optionLabel }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <input class="js-eoi-workflow-field"
                                            type="{{ $eoiField['type'] ?? 'text' }}"
                                            value="{{ $eoiField['value'] ?? '' }}"
                                            data-field-key="{{ $eoiField['key'] ?? '' }}"
                                            data-eoi-id="{{ $eoiField['eoi_id'] ?? '' }}"
                                            {{ (!$wfChecklistInteractive || !$wfViewIsCurrent) ? 'disabled' : '' }}>
                                    @endif
                                </label>
                            @endforeach
                        </div>
                    @endif
                </div>
                @endif

                @if(!empty($wfShowStaffStageTools) || !empty($wfShowActivityOrigins))
                @if(empty($wfShowHtmlLayout))
                <h3 class="workflow-v2-section-label">Checklist</h3>
                @endif
                <div id="workflow-v2-checklist-container"
                    data-readonly="{{ (!$wfChecklistInteractive || !$wfViewIsCurrent) ? '1' : '0' }}">
                    @if(count($checklistRows) > 0)
                        <div class="workflow-v2-checklist" id="workflow-v2-checklist">
                            @foreach($checklistRows as $checkIndex => $checkItem)
                                @php
                                    $itemDone = !empty($checkItem['done']);
                                    $itemRequired = !empty($checkItem['required']);
                                    $itemId = $checkItem['id'] ?? null;
                                    $itemOrigin = $checkItem['origin'] ?? '';
                                    $itemOriginLabel = $checkItem['origin_label'] ?? '';
                                    // All incomplete items on the current stage are open (any order).
                                    $itemActive = $wfChecklistInteractive
                                        && $wfViewIsCurrent
                                        && !$itemDone
                                        && !empty($itemId);
                                    $itemDisabled = !$itemActive;
                                @endphp
                                <div class="workflow-v2-checklist-item {{ $itemDone ? 'is-done' : '' }} {{ $itemDisabled && !$itemDone && $itemOriginLabel === '' ? 'is-locked-item' : '' }}"
                                    data-checklist-id="{{ $itemId ?? '' }}"
                                    data-checklist-index="{{ $checkIndex }}"
                                    data-required="{{ $itemRequired ? '1' : '0' }}"
                                    @if($itemOrigin !== '') data-origin="{{ $itemOrigin }}" @endif>
                                    <input type="checkbox"
                                        class="workflow-v2-checklist-checkbox"
                                        {{ $itemDone ? 'checked' : '' }}
                                        {{ $itemDisabled ? 'disabled' : '' }}
                                        data-checklist-id="{{ $itemId ?? '' }}"
                                        aria-label="{{ $checkItem['label'] }}">
                                    <span class="workflow-v2-checklist-label">{{ $checkItem['label'] }}</span>
                                    @if($itemOriginLabel !== '')
                                        <span class="workflow-v2-origin-badge is-{{ $itemOrigin }}">{{ $itemOriginLabel }}</span>
                                    @endif
                                    @if($itemRequired && empty($wfShowHtmlLayout))
                                        <span class="workflow-v2-required-badge">Required</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="workflow-v2-checklist-empty" id="workflow-v2-checklist-empty">
                            No checklist items for this stage.
                            Add items from Client Portal &rarr; Documents, or configure templates in Admin Console.
                        </div>
                    @endif
                </div>
                @endif

                @if(!empty($wfShowStaffStageTools))
                <div id="workflow-v2-file-note-section" class="workflow-v2-file-note"
                    style="{{ ($stageDisplay && !empty($stageDisplay['file_note_section'])) ? '' : 'display:none;' }}">
                    <h3 class="workflow-v2-section-label">{{ !empty($wfShowHtmlLayout) ? 'File note' : 'File Note (Record Keeping)' }}</h3>
                    <div id="workflow-v2-file-note-history"
                        class="workflow-v2-file-note-history {{ empty($fileNoteBody) ? 'is-empty' : '' }}"
                        @if(empty($fileNoteBody)) style="display:none;" @endif>{{ $fileNoteBody ?? '' }}</div>
                    <textarea id="workflow-v2-file-note-input"
                        rows="4"
                        placeholder="e.g. {{ now()->format('d/m/y') }} — client emailed re signed agreement..."
                        aria-label="Workflow file note"
                        {{ ($wfChecklistInteractive && ($wfViewIsPrevious || !$wfViewIsCurrent)) ? 'disabled' : '' }}></textarea>
                    @if(empty($wfShowHtmlLayout))
                    <p class="workflow-v2-file-note-hint">Auto-stamped with user + timestamp when you advance to the next stage.</p>
                    @endif
                </div>
                @endif

                @if(!empty($wfShowStaffStageTools) || ($wfShowFooterAdvance && !$isDiscontinued))
                <div class="workflow-v2-footer">
                    @if(!empty($wfShowStaffStageTools))
                    <div id="workflow-v2-footer-outstanding"
                        class="workflow-v2-outstanding {{ $outstandingRequired > 0 ? '' : 'is-clear' }}">
                        <span class="workflow-v2-outstanding-dot"></span>
                        <span id="workflow-v2-outstanding-text">
                            @if(!empty($wfShowHtmlLayout))
                                {{ !empty($visaRequestBlocksAdvance) ? 'Complete the open request first' : ($outstandingRequired > 0 ? 'Complete all checks and fields' : 'Ready to continue') }}
                            @elseif($outstandingRequired > 0)
                                {{ $outstandingRequired }} Required item{{ $outstandingRequired === 1 ? '' : 's' }} outstanding
                            @else
                                All required items complete
                            @endif
                        </span>
                    </div>
                    @endif

                    @if($wfShowFooterAdvance && !$isDiscontinued)
                        <button class="workflow-v2-advance-btn js-workflow-advance-btn"
                            id="{{ $wfAdvanceButtonId }}"
                            data-matter-id="{{ $matter->id }}"
                            data-next-stage-name="{{ $nextStageName ?? '' }}"
                            data-current-stage-name="{{ $currentStageName ?? '' }}"
                            title="Proceed to Next Stage"
                            style="{{ ($viewStageId && $currentStageId && (int) $viewStageId === (int) $currentStageId) ? '' : 'display:none;' }}"
                            {{ $wfAdvanceDisabled ? 'disabled' : '' }}>
                            @if(!empty($wfShowHtmlLayout))
                                {{ !empty($isLastStage) ? 'Close file' : 'Complete stage' }}
                            @else
                                Advance to next stage &rarr;
                            @endif
                        </button>
                    @endif
                    @if(!empty($wfShowEoiLayout) && $wfViewIsPrevious)
                        <button type="button"
                            class="workflow-v2-eoi-reopen-btn"
                            id="workflow-v2-eoi-reopen-stage"
                            data-matter-id="{{ $matter->id }}"
                            data-stage-id="{{ $viewStageId }}">
                            Reopen this stage
                        </button>
                        <span class="workflow-v2-eoi-reopen-hint">Later stages must be completed again.</span>
                    @endif
                    @if(!empty($wfShowVisaLayout) && $wfViewIsPrevious)
                        <button type="button"
                            class="workflow-v2-eoi-reopen-btn"
                            id="workflow-v2-visa-reopen-stage"
                            data-matter-id="{{ $matter->id }}"
                            data-stage-id="{{ $viewStageId }}">
                            Reopen this stage
                        </button>
                        <span class="workflow-v2-eoi-reopen-hint">Later stages must be completed again.</span>
                    @endif
                </div>
                @endif
            </main>
            @if(!empty($wfShowVisaLayout))
                <div id="workflow-v2-visa-requests-other">
                    @if(count($visaOtherRequests) > 0)
                        <section class="workflow-v2-eoi-card" id="workflow-v2-visa-other-requests">
                            <h2 class="workflow-v2-eoi-card-title">Requests at other stages</h2>
                            @foreach($visaOtherRequests as $visaRequest)
                                @if(($visaRequest['status'] ?? '') === 'Open')
                                    <div class="workflow-v2-visa-rfi-other">
                                        <span>
                                            <b>{{ $visaRequest['type'] ?? '' }}</b> {{ $visaRequest['ref'] ?? '' }}<br>
                                            <span class="workflow-v2-eoi-empty">{{ $visaRequest['stage_name'] ?? '' }}</span>
                                        </span>
                                        @if(!empty($visaRequest['due_label']))
                                            <span class="workflow-v2-alert-pill is-{{ ($visaRequest['due_class'] ?? '') === 'r' ? 'urgent' : (($visaRequest['due_class'] ?? '') === 'a' ? 'soon' : 'check') }}">{{ $visaRequest['due_label'] }}</span>
                                        @endif
                                    </div>
                                @else
                                    @include('crm.clients.tabs.partials.workflow-v2-visa-request-card', [
                                        'visaRequest' => $visaRequest,
                                        'visaRequestCanEdit' => false,
                                        'visaRequestTypes' => $visaRequestTypes,
                                        'visaRequestCheckLabels' => $visaRequestCheckLabels,
                                        'visaRequestExtensions' => $visaRequestExtensions,
                                    ])
                                @endif
                            @endforeach
                        </section>
                    @endif
                </div>
                <section class="workflow-v2-eoi-card" id="workflow-v2-visa-tasks">
                    <h2 class="workflow-v2-eoi-card-title">Tasks</h2>
                    <div id="workflow-v2-visa-task-list">
                        @forelse(($visaWorkflowPanel['tasks'] ?? []) as $visaTask)
                            <div class="workflow-v2-eoi-task {{ !empty($visaTask['is_done']) ? 'is-done' : '' }}" data-task-id="{{ $visaTask['id'] }}">
                                <input type="checkbox" class="js-visa-workflow-task-toggle" data-task-id="{{ $visaTask['id'] }}" {{ !empty($visaTask['is_done']) ? 'checked' : '' }} aria-label="Done: {{ $visaTask['title'] }}">
                                <span class="workflow-v2-eoi-task-body">
                                    <b>{{ $visaTask['title'] }}</b>
                                    <span>{{ implode(', ', array_filter([$visaTask['task_type'] ?? '', $visaTask['officer'] ?? '', !empty($visaTask['due_date']) ? 'due '.$visaTask['due_date'] : ''])) }}</span>
                                </span>
                                <button type="button" class="js-visa-workflow-task-remove" data-task-id="{{ $visaTask['id'] }}">Remove</button>
                            </div>
                        @empty
                            <p class="workflow-v2-eoi-empty">No tasks yet.</p>
                        @endforelse
                    </div>
                    <form id="workflow-v2-visa-task-form" class="workflow-v2-eoi-task-form">
                        <label>Task<input type="text" name="title" required></label>
                        <label>Type
                            <select name="task_type">
                                @foreach(($visaWorkflowPanel['task_types'] ?? ['Task']) as $taskType)
                                    <option value="{{ $taskType }}">{{ $taskType }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Due date<input type="date" name="due_date"></label>
                        <label>Officer
                            <select name="officer_staff_id">
                                <option value="">Unassigned</option>
                                @foreach(($visaWorkflowPanel['officers'] ?? []) as $officer)
                                    <option value="{{ $officer['id'] }}">{{ $officer['name'] }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit">Add</button>
                    </form>
                </section>
                <section class="workflow-v2-eoi-card" id="workflow-v2-visa-history">
                    <h2 class="workflow-v2-eoi-card-title">Activity history</h2>
                    <ol class="workflow-v2-eoi-history-list" id="workflow-v2-visa-history-list">
                        @forelse(($visaWorkflowPanel['history'] ?? []) as $historyRow)
                            <li>{{ $historyRow['at'] ?? '' }}: {{ $historyRow['body'] ?? '' }}</li>
                        @empty
                            <li class="workflow-v2-eoi-empty">No activity yet.</li>
                        @endforelse
                    </ol>
                </section>
            @endif
            @if(!empty($wfShowEoiLayout))
                <section class="workflow-v2-eoi-card" id="workflow-v2-eoi-tasks">
                    <h2 class="workflow-v2-eoi-card-title">Tasks and requests</h2>
                    <div id="workflow-v2-eoi-task-list">
                        @forelse(($eoiWorkflowPanel['tasks'] ?? []) as $eoiTask)
                            <div class="workflow-v2-eoi-task {{ !empty($eoiTask['is_done']) ? 'is-done' : '' }}" data-task-id="{{ $eoiTask['id'] }}">
                                <input type="checkbox" class="js-eoi-workflow-task-toggle" data-task-id="{{ $eoiTask['id'] }}" {{ !empty($eoiTask['is_done']) ? 'checked' : '' }} aria-label="Done: {{ $eoiTask['title'] }}">
                                <span class="workflow-v2-eoi-task-body">
                                    <b>{{ $eoiTask['title'] }}</b>
                                    <span>{{ implode(', ', array_filter([$eoiTask['task_type'] ?? '', $eoiTask['officer'] ?? '', !empty($eoiTask['due_date']) ? 'due '.$eoiTask['due_date'] : ''])) }}</span>
                                </span>
                                <button type="button" class="js-eoi-workflow-task-remove" data-task-id="{{ $eoiTask['id'] }}">Remove</button>
                            </div>
                        @empty
                            <p class="workflow-v2-eoi-empty">No tasks yet.</p>
                        @endforelse
                    </div>
                    <form id="workflow-v2-eoi-task-form" class="workflow-v2-eoi-task-form">
                        <label>Task or request<input type="text" name="title" required></label>
                        <label>Type
                            <select name="task_type">
                                @foreach(($eoiWorkflowPanel['task_types'] ?? ['Task']) as $taskType)
                                    <option value="{{ $taskType }}">{{ $taskType }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Due date<input type="date" name="due_date"></label>
                        <label>Officer
                            <select name="officer_staff_id">
                                <option value="">Unassigned</option>
                                @foreach(($eoiWorkflowPanel['officers'] ?? []) as $officer)
                                    <option value="{{ $officer['id'] }}">{{ $officer['name'] }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit">Add</button>
                    </form>
                </section>
                <section class="workflow-v2-eoi-card" id="workflow-v2-eoi-history">
                    <h2 class="workflow-v2-eoi-card-title">Activity history</h2>
                    <ol class="workflow-v2-eoi-history-list" id="workflow-v2-eoi-history-list">
                        @forelse(($eoiWorkflowPanel['history'] ?? []) as $historyRow)
                            <li>{{ $historyRow['at'] ?? '' }}: {{ $historyRow['body'] ?? '' }}</li>
                        @empty
                            <li class="workflow-v2-eoi-empty">No activity yet.</li>
                        @endforelse
                    </ol>
                </section>
            @endif
            @if(!empty($wfShowHtmlLayout))
            </div>
            @endif
        </div>

        @if(!empty($stagesPayload))
            <script type="application/json" id="workflow-v2-stages-data">
                {!! json_encode([
                    'stages' => $stagesPayload,
                    'currentStageId' => $currentStageId,
                    'totalStages' => $totalStages,
                    'eoiPanel' => !empty($wfShowEoiLayout) ? $eoiWorkflowPanel : null,
                    'visaPanel' => !empty($wfShowVisaLayout) ? $visaWorkflowPanel : null,
                ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}
            </script>
        @endif
    @else
        <div class="workflow-v2-empty">
            <p>No workflow stages defined. Add stages from Admin Console &rarr; Workflows.</p>
        </div>
    @endif
@else
    <div class="workflow-v2-empty">
        <p>No matter selected. Please select a matter from the sidebar dropdown.</p>
    </div>
@endif
