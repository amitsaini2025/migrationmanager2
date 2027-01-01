@extends('layouts.crm_client_detail')
@section('title', 'EOI/ROI Sheet')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/listing-container.css') }}">
<link rel="stylesheet" href="{{ asset('css/listing-pagination.css') }}">
<style>
.gsm{background:linear-gradient(135deg,#f5f7fa 0%,#c3cfe2 100%);border-radius:10px;padding:28px 32px 40px;min-height:78vh;font-size:14.5px;line-height:1.5;color:#343a40;min-width:0}
.gsm *,.gsm-dialog *{box-sizing:border-box}.gsm h1,.gsm h2,.gsm h3,.gsm p{margin:0}
.gsm-head{display:flex;flex-wrap:wrap;gap:12px;align-items:center;border-bottom:2px solid #d5d9e0;padding-bottom:16px;margin-bottom:22px}.gsm h1{font-size:25px;font-weight:700;display:flex;gap:10px;align-items:center}
.gsm h2{font-size:18px;font-weight:700;margin-bottom:14px;display:flex;gap:8px;align-items:center}.gsm h3{font-size:15px;font-weight:700}
.gsm-card{background:#fff;border:1px solid #e3e6eb;border-radius:8px;box-shadow:0 2px 8px #0000000f;padding:20px;margin-bottom:20px;min-width:0}
.gsm-row{display:flex;flex-wrap:wrap;gap:10px;align-items:center}.gsm-right{margin-left:auto}.gsm-mut{color:#626b74}.gsm-sm{font-size:13px}
.gsm button,.gsm .btn,.gsm-dialog button{font:600 14px "Segoe UI",system-ui,sans-serif;border:1px solid #ced4da;border-radius:6px;background:#fff;color:#495057;padding:8px 15px;min-height:38px;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:6px}
.gsm button:hover:not(:disabled),.gsm .btn:hover{filter:brightness(.96)}.gsm button:disabled{opacity:.5;cursor:not-allowed}
.gsm .b-main{background:linear-gradient(135deg,#667eea,#764ba2);border-color:transparent;color:#fff}.gsm .b-save{background:#2f8038;border-color:#2f8038;color:#fff}.gsm .b-grey{background:#6c757d;border-color:#6c757d;color:#fff}.gsm .b-del,.gsm-dialog .b-del{background:#c04433;border-color:#c04433;color:#fff}.gsm .b-blue{background:#4169e1;border-color:#4169e1;color:#fff}
.gsm .b-link{border:0;background:none;padding:0;min-height:0;color:#2f62d9;text-align:left;display:inline}.gsm a.lnk{color:#2f62d9;font-weight:600;text-decoration:none}.gsm a.lnk:hover,.gsm .b-link:hover{text-decoration:underline}
.gsm :focus-visible{outline:3px solid #667eea;outline-offset:2px}
.gsm label.f{display:block;font-size:13px;font-weight:600;color:#495057}.gsm label.f input,.gsm label.f select,.gsm label.f textarea,.gsm .inp{display:block;width:100%;min-height:40px;border:1px solid #dde1ea;border-radius:5px;background:#fdfdff;padding:8px 11px;font:400 14.5px "Segoe UI",system-ui,sans-serif;color:#343a40;margin-top:5px}
.gsm textarea{min-height:76px;resize:vertical}.gsm input[type=checkbox]{width:18px;height:18px;margin:0;accent-color:#4169e1;flex:none}
.gsm-g2{display:grid;grid-template-columns:1fr 1fr;gap:18px 20px}.gsm-g3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px 20px;margin-top:18px}.gsm-ga{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px}
.gsm-scroll{overflow-x:auto}.gsm table{width:100%;border-collapse:collapse}.gsm th{background:linear-gradient(135deg,#f8f9fa,#e9ecef);text-align:left;font-size:12.5px;font-weight:700;text-transform:uppercase;letter-spacing:.03em;padding:13px 11px;border-bottom:2px solid #dee2e6;white-space:nowrap}.gsm td{padding:12px 11px;border-bottom:1px solid #edf0f3;vertical-align:top}.gsm .n{text-align:right}
.gsm-pill{display:inline-block;border-radius:99px;padding:3px 11px;font-size:12.5px;font-weight:700;background:#e9ecef;color:#495057;white-space:nowrap}.gsm-pill.solid{background:#3f73e6;color:#fff}.gsm-pill.g{background:#d9f0de;color:#1d6a2c}.gsm-pill.a{background:#fdf0cd;color:#7d5700}.gsm-pill.r{background:#f9dcd7;color:#a32f1e}.gsm-pill.b{background:#dfe8fd;color:#2750b8}
.gsm-info{background:#d6eaf0;border-radius:5px;padding:12px 14px;color:#0c5460}.gsm-warn{background:#fdf1cf;border:1px solid #f0c75e;border-radius:6px;padding:13px 15px;color:#5c4300}.gsm-ok{background:#def2e2;border:1px solid #a3d5ad;border-radius:6px;padding:13px 15px;color:#1d5a2a}.gsm-note{background:#f4f6f9;border-radius:6px;padding:12px 14px;margin-bottom:14px}
.gsm-chips-row{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:16px 0 0}.gsm-chips{display:flex;flex-wrap:wrap;gap:7px;margin:0}.gsm-chips-row #resetFilters{margin-left:auto;flex:none;white-space:nowrap}.gsm .gsm-chips [aria-pressed=true]{background:linear-gradient(135deg,#667eea,#764ba2);border-color:transparent;color:#fff}.gsm-sheet .inp{min-height:36px;margin:0;padding:5px 8px;font-size:14px}.gsm-sheet select.inp{min-width:118px}.gsm-sheet input[type=date].inp{min-width:138px}.gsm-sheet input.na{min-width:170px}.gsm-sheet tbody tr:hover{background:#f8faff}
@media(max-width:760px){.gsm{padding:18px 14px}.gsm-g2,.gsm-g3{grid-template-columns:minmax(0,1fr)}.gsm-card{padding:15px}}

.active-filters-badge{background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);color:#fff;padding:4px 12px;border-radius:12px;font-size:12px;font-weight:600;margin-left:10px}
.gsm .per-page-control{flex-wrap:nowrap;align-items:center;white-space:nowrap}
.gsm .per-page-select{width:auto;display:inline-block;margin:0 0 0 8px;min-height:38px}
.gsm-filter-bar{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end}
.gsm-filter-bar label.f{flex:1 1 160px;min-width:140px}

.sortable{cursor:pointer;user-select:none;position:relative;padding-right:20px !important}
.sortable:hover{background:rgba(102,126,234,.1)}
.sortable::after{content:'⇅';font-family:inherit;font-weight:600;position:absolute;right:8px;opacity:.35;font-size:11px;line-height:1}
.sortable.asc::after{content:'↑';opacity:1;color:#667eea}
.sortable.desc::after{content:'↓';opacity:1;color:#667eea}

.eoi-comments-cell{margin-top:4px;min-height:16px;font-size:12px;line-height:1.4;word-wrap:break-word;white-space:normal}
.eoi-comments-cell .warning-text{color:#dc3545;font-weight:500;display:block;margin-bottom:4px}
.eoi-comments-cell.comment-cell-editable{cursor:text;vertical-align:top}
.eoi-comments-cell.comment-cell-editable:hover .sheet-comment-text:not(.is-editing){background:#f8fafc;box-shadow:inset 0 0 0 1px #cbd5e1;border-radius:4px}
.eoi-comments-cell .sheet-comment-text{display:block;max-height:3.6em;overflow:hidden;text-overflow:ellipsis;white-space:pre-wrap;word-break:break-word}
.eoi-comments-cell .sheet-comment-text.is-placeholder{color:#94a3b8;font-style:italic}
.eoi-comments-cell .sheet-comment-edit{width:100%;min-width:180px;min-height:72px;font-size:12px;line-height:1.4;padding:6px 8px;border:1px solid #3b82f6;border-radius:4px;resize:vertical;box-shadow:0 0 0 2px rgba(59,130,246,.15)}
.eoi-comments-cell .sheet-comment-edit:disabled{opacity:.7;cursor:wait}
.eoi-comments-cell .sheet-comment-hint{display:none}

.listing-container .card-body{overflow:visible}
#table-scroll-container{overflow:auto !important;position:relative;-webkit-overflow-scrolling:touch}
#table-scroll-container::-webkit-scrollbar{height:10px;width:10px}
#table-scroll-container::-webkit-scrollbar-thumb{background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);border-radius:8px}

#eoi-roi-sheet-table{width:max-content;min-width:100%;border-collapse:collapse}
#eoi-roi-sheet-table th{white-space:nowrap}
#eoi-roi-sheet-table td{white-space:normal;max-width:none;overflow:visible;text-overflow:clip;vertical-align:top}
#eoi-roi-sheet-table thead th{position:sticky;top:0;z-index:11}
#eoi-roi-sheet-table .client-cell{min-width:128px;max-width:148px}
#eoi-roi-sheet-table .client-cell-main{display:flex;align-items:flex-start;gap:6px}
#eoi-roi-sheet-table .client-cell .pin-star{margin-top:2px;flex:none}
#eoi-roi-sheet-table .client-cell .lnk,#eoi-roi-sheet-table .client-cell .gsm-sm{white-space:normal;word-break:break-word}
#eoi-roi-sheet-table .client-cell .sheet-comment-edit{min-width:0;width:100%}
#eoi-roi-sheet-table .alert-cell{min-width:96px;max-width:118px}
#eoi-roi-sheet-table .alert-cell .gsm-sm{min-width:0;max-width:110px;white-space:normal;word-break:break-word}
#eoi-roi-sheet-table .eoi-alert-more{min-height:0;padding:0;border:0;background:none;color:#2f62d9;font:inherit;font-weight:600;cursor:pointer;display:inline}
#eoi-roi-sheet-table .eoi-alert-more:hover{text-decoration:underline;filter:none}
#eoi-roi-sheet-table .eoi-alert-extra{margin-top:4px}
#eoi-roi-sheet-table .eoi-alert-extra .gsm-sm{margin-top:2px}
#eoi-roi-sheet-table .occ-cell{min-width:108px;max-width:128px;white-space:normal;word-break:break-word}
#eoi-roi-sheet-table .roi-cell{min-width:64px;max-width:84px;white-space:normal;word-break:break-word}
#eoi-roi-sheet-table .workflow-cell{min-width:108px;max-width:128px}
#eoi-roi-sheet-table .workflow-cell .lnk{white-space:normal;word-break:break-word}
#eoi-roi-sheet-table th.col-compact{white-space:normal}
#eoi-roi-sheet-table select.inp{max-width:150px}
#eoi-roi-sheet-table input[type=date].inp{max-width:150px}
#eoi-roi-sheet-table input.na{max-width:180px}

.listing-container .pin-star{width:18px;height:18px;cursor:pointer;color:#cbd5e0;transition:color .2s ease,transform .2s ease;vertical-align:middle}
.listing-container .pin-star:hover{color:#f59e0b;transform:scale(1.2)}
.listing-container .pin-star.pinned{color:#f59e0b;filter:drop-shadow(0 0 4px rgba(245,158,11,.35))}
.listing-container .pin-star.pinned:hover{color:#cbd5e0}

.gsm-check-row{display:flex;flex-wrap:wrap;gap:10px 16px;margin-top:8px}
.gsm-pager{margin-top:16px}
.gsm-pager .pagination{display:flex;list-style:none;padding:0;margin:0;justify-content:center;flex-wrap:wrap;gap:3px}
.gsm-pager .pagination li{margin:0;list-style:none}
.eoi-sheet-col-hidden{display:none !important}
.sheet-column-toggle{position:relative}
.sheet-column-toggle-btn{min-height:38px}
.sheet-column-dropdown{display:none;position:absolute;top:calc(100% + 6px);right:0;z-index:30;min-width:230px;max-height:360px;overflow:auto;background:#fff;border:1px solid #d5d9e0;border-radius:8px;box-shadow:0 8px 20px #0000001f}
.sheet-column-dropdown.show{display:block}
.sheet-column-dropdown-header,.sheet-column-option{display:flex;align-items:center;gap:10px;padding:8px 14px;margin:0;font-size:13px;font-weight:600;color:#374151;cursor:pointer}
.sheet-column-dropdown-header{border-bottom:1px solid #e5e7eb;background:#f8f9fa}
.sheet-column-option:hover{background:#f8faff}
.sheet-column-visible-count{background:rgba(255,255,255,.25);border-radius:99px;padding:1px 7px;font-size:12px}
</style>
@endsection

@section('content')
@php
    $sheetToggleableColumns = $sheetToggleableColumns ?? \App\Support\EoiRoiSheetPresenter::toggleableTableColumns();
    $sheetVisibleColumns = $sheetVisibleColumns ?? array_keys($sheetToggleableColumns);
    $emptyColspan = 2 + count($sheetVisibleColumns);
    $sheetColClass = function (string $column) use ($sheetVisibleColumns): string {
        return \App\Support\EoiRoiSheetPresenter::isTableColumnVisible($column, $sheetVisibleColumns)
            ? ''
            : ' eoi-sheet-col-hidden';
    };
@endphp
<div class="listing-container">
    <section class="listing-section" style="padding-top: 16px;">
        <div class="listing-section-body">
            <main class="gsm">
                <div class="gsm-head">
                    <h1>
                        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2M3 9h18M3 15h18M12 3v18"/></svg>
                        EOI/ROI Sheet
                    </h1>
                </div>

                <section class="gsm-card">
                    <form action="{{ route('clients.sheets.eoi-roi') }}" method="get" id="filterForm">
                        <input type="hidden" name="per_page" value="{{ $perPage }}">
                        <input type="hidden" name="chip" id="chip" value="{{ $activeChip }}">
                        <div class="gsm-ga">
                            <label class="f" for="search">Search
                                <input id="search" name="search" type="search" value="{{ request('search') }}" placeholder="Name, ID, EOI, occupation">
                            </label>
                            <label class="f" for="stage">Stage
                                <select id="stage" name="stage">
                                    <option value="">All stages</option>
                                    @foreach($stages as $stageKey => $stageLabel)
                                        <option value="{{ $stageKey }}" {{ (string) request('stage') === (string) $stageKey ? 'selected' : '' }}>{{ $stageLabel }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="f" for="handling_office">Handling office
                                <select id="handling_office" name="handling_office">
                                    <option value="">All offices</option>
                                    <option value="unassigned" {{ request('handling_office') === 'unassigned' ? 'selected' : '' }}>Not set</option>
                                    @foreach($handlingOffices as $office)
                                        <option value="{{ $office->id }}" {{ (string) request('handling_office') === (string) $office->id ? 'selected' : '' }}>{{ $office->office_name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="f" for="migration_agent">Migration agent
                                <select id="migration_agent" name="migration_agent">
                                    <option value="">All agents</option>
                                    <option value="unassigned" {{ request('migration_agent') === 'unassigned' ? 'selected' : '' }}>Not set</option>
                                    @foreach($migrationAgents as $officer)
                                        <option value="{{ $officer->id }}" {{ (string) request('migration_agent') === (string) $officer->id ? 'selected' : '' }}>{{ trim($officer->first_name.' '.$officer->last_name) }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="f" for="person_responsible">Person responsible
                                <select id="person_responsible" name="person_responsible">
                                    <option value="">All staff</option>
                                    <option value="unassigned" {{ request('person_responsible') === 'unassigned' ? 'selected' : '' }}>Not set</option>
                                    @foreach($personResponsibleStaff as $officer)
                                        <option value="{{ $officer->id }}" {{ (string) request('person_responsible') === (string) $officer->id ? 'selected' : '' }}>{{ trim($officer->first_name.' '.$officer->last_name) }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="f" for="person_assisting">Person assisting
                                <select id="person_assisting" name="person_assisting">
                                    <option value="">All staff</option>
                                    <option value="unassigned" {{ request('person_assisting') === 'unassigned' ? 'selected' : '' }}>Not set</option>
                                    @foreach($personAssistingStaff as $officer)
                                        <option value="{{ $officer->id }}" {{ (string) request('person_assisting') === (string) $officer->id ? 'selected' : '' }}>{{ trim($officer->first_name.' '.$officer->last_name) }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="f" for="state">State
                                <select id="state" name="state">
                                    <option value="">All states</option>
                                    @foreach(['ACT' => 'ACT', 'NSW' => 'NSW', 'NT' => 'NT', 'QLD' => 'QLD', 'SA' => 'SA', 'TAS' => 'TAS', 'VIC' => 'VIC', 'WA' => 'WA', 'FED' => 'Federal', 'Offshore' => 'Offshore'] as $stateValue => $stateLabel)
                                        <option value="{{ $stateValue }}" {{ request('state') === $stateValue || (is_array(request('state')) && in_array($stateValue, request('state'))) ? 'selected' : '' }}>{{ $stateLabel }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="f" for="sort_by">Sort by
                                <select id="sort_by" name="sort_by">
                                    <option value="urgent" {{ $sortBy === 'urgent' ? 'selected' : '' }}>Most urgent</option>
                                    <option value="name" {{ $sortBy === 'name' ? 'selected' : '' }}>Client name</option>
                                    <option value="stage" {{ $sortBy === 'stage' ? 'selected' : '' }}>Stage</option>
                                    <option value="follow" {{ $sortBy === 'follow' ? 'selected' : '' }}>Follow-up date</option>
                                    <option value="points" {{ $sortBy === 'points' ? 'selected' : '' }}>Highest points</option>
                                </select>
                            </label>
                        </div>
                        <div class="gsm-chips-row">
                            <div class="gsm-chips" id="chips">
                                @foreach($chips as $chipKey => $chipLabel)
                                    <button type="button" data-chip="{{ $chipKey }}" aria-pressed="{{ $activeChip === $chipKey ? 'true' : 'false' }}">{{ $chipLabel }}</button>
                                @endforeach
                            </div>
                        </div>
                    </form>
                </section>

                <section class="gsm-card">
                    <div class="gsm-row" style="margin-bottom:12px">
                        <b>{{ \App\Support\EoiRoiSheetPresenter::listingCount((int) $clientFileCount, (int) $rows->total()) }}</b>
                        <a href="{{ route('clients.sheets.eoi-roi', ['per_page' => $perPage]) }}" class="btn" id="resetFilters">Clear filters</a>
                        <span class="gsm-mut gsm-sm">Follow-up and next action can be edited in the sheet.</span>
                        <div class="gsm-right gsm-row per-page-control">
                            <div class="sheet-column-toggle">
                                <button type="button" class="b-main sheet-column-toggle-btn" id="sheetColumnToggleBtn" aria-expanded="false" aria-controls="sheetColumnDropdown" title="Choose columns to display">
                                    @icon('columns-3')
                                    <span class="sheet-column-visible-count" id="sheetColumnVisibleCount">{{ count($sheetVisibleColumns) }}</span>
                                </button>
                                <div class="sheet-column-dropdown" id="sheetColumnDropdown">
                                    <label class="sheet-column-dropdown-header">
                                        <input type="checkbox" id="sheetToggleAllColumns" {{ count($sheetVisibleColumns) === count($sheetToggleableColumns) ? 'checked' : '' }}>
                                        <span>Display All</span>
                                    </label>
                                    @foreach($sheetToggleableColumns as $columnKey => $columnLabel)
                                        <label class="sheet-column-option">
                                            <input type="checkbox" name="sheet_column" value="{{ $columnKey }}" {{ in_array($columnKey, $sheetVisibleColumns, true) ? 'checked' : '' }}>
                                            <span>{{ $columnLabel }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                            <label for="per_page" class="gsm-sm gsm-mut">Show:</label>
                            <select name="per_page" id="per_page" class="inp per-page-select">
                                @foreach([10, 20, 25, 50, 100, 200] as $option)
                                    <option value="{{ $option }}" {{ $perPage == $option ? 'selected' : '' }}>
                                        {{ $option }} / page
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="gsm-scroll gsm-sheet" id="table-scroll-container">
                            <table class="eoi-roi-table" id="eoi-roi-sheet-table">
                                <thead>
                                    <tr>
                                        <th data-sheet-col="num" class="n">#</th>
                                        <th data-sheet-col="client" class="sortable col-compact {{ request('sort') == 'client_name' ? (request('direction') == 'asc' ? 'asc' : 'desc') : '' }}" data-sort="client_name">Client</th>
                                        <th data-sheet-col="alert" class="col-compact {{ trim($sheetColClass('alert')) }}">Alert</th>
                                        <th data-sheet-col="eoi_ref" class="sortable {{ request('sort') == 'eoi_number' ? (request('direction') == 'asc' ? 'asc' : 'desc') : '' }} {{ trim($sheetColClass('eoi_ref')) }}" data-sort="eoi_number">EOI ref</th>
                                        <th data-sheet-col="subclasses" class="{{ trim($sheetColClass('subclasses')) }}">Subclass(es)</th>
                                        <th data-sheet-col="states" class="{{ trim($sheetColClass('states')) }}">State(s)</th>
                                        <th data-sheet-col="occupation" class="sortable col-compact {{ request('sort') == 'occupation' ? (request('direction') == 'asc' ? 'asc' : 'desc') : '' }} {{ trim($sheetColClass('occupation')) }}" data-sort="occupation">Occupation</th>
                                        <th data-sheet-col="points" class="sortable {{ request('sort') == 'individual_points' ? (request('direction') == 'asc' ? 'asc' : 'desc') : '' }} {{ trim($sheetColClass('points')) }}" data-sort="individual_points">Points</th>
                                        <th data-sheet-col="submission" class="sortable {{ request('sort') == 'submission_date' ? (request('direction') == 'asc' ? 'asc' : 'desc') : '' }} {{ trim($sheetColClass('submission')) }}" data-sort="submission_date">Submission</th>
                                        <th data-sheet-col="roi" class="col-compact {{ trim($sheetColClass('roi')) }}">ROI</th>
                                        <th data-sheet-col="status" class="sortable {{ request('sort') == 'eoi_status' ? (request('direction') == 'asc' ? 'asc' : 'desc') : '' }} {{ trim($sheetColClass('status')) }}" data-sort="eoi_status">Status</th>
                                        <th data-sheet-col="workflow_stage" class="col-compact {{ trim($sheetColClass('workflow_stage')) }}">Workflow stage</th>
                                        <th data-sheet-col="handling_office" class="{{ trim($sheetColClass('handling_office')) }}">Handling office</th>
                                        <th data-sheet-col="migration_agent" class="{{ trim($sheetColClass('migration_agent')) }}">Migration agent</th>
                                        <th data-sheet-col="person_assisting" class="{{ trim($sheetColClass('person_assisting')) }}">Person assisting</th>
                                        <th data-sheet-col="follow_up" class="{{ trim($sheetColClass('follow_up')) }}">Follow-up</th>
                                        <th data-sheet-col="next_action" class="{{ trim($sheetColClass('next_action')) }}">Next action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @if($rows->isEmpty())
                                        <tr>
                                            <td colspan="{{ $emptyColspan }}" class="text-center text-muted py-4">No files match these filters.</td>
                                        </tr>
                                    @else
                                        @foreach($rows as $row)
                                            @php
                                                $encodedClientId = base64_encode(convert_uuencode($row->client_id));
                                                $eoiPageUrl = route('clients.detail', [
                                                    'client_id' => $encodedClientId,
                                                    'client_unique_matter_ref_no' => $row->matter_id,
                                                    'tab' => 'eoiroi'
                                                ]);
                                                $workflowPageUrl = route('clients.detail', [
                                                    'client_id' => $encodedClientId,
                                                    'client_unique_matter_ref_no' => $row->matter_id,
                                                    'tab' => 'workflow'
                                                ]);
                                                $subclasses = json_decode($row->eoi_subclasses ?? '[]', true) ?? [];
                                                $states = is_array($row->eoi_states ?? null) ? $row->eoi_states : (json_decode($row->eoi_states ?? '[]', true) ?: []);
                                                if (empty($states) && !empty($row->EOI_state ?? null)) {
                                                    $states = [ $row->EOI_state ];
                                                }
                                                $roi = data_get($row, 'EOI_ROI') ?? data_get($row, 'eoi_roi');
                                                $status = data_get($row, 'eoi_status');
                                                $alert = $row->alert ?? ['label' => '', 'pill' => '', 'text' => '', 'extra' => 0];
                                                $workflow = $row->workflow ?? ['label' => '—', 'pill' => ''];
                                                $sheetComment = trim((string) ($row->sheet_comments ?? ''));
                                                $clientName = trim(($row->first_name ?? '').' '.($row->last_name ?? ''));
                                            @endphp
                                            <tr>
                                                <td data-sheet-col="num" class="n">{{ ($rows->firstItem() ?? 1) + $loop->index }}</td>
                                                <td data-sheet-col="client" class="client-cell">
                                                    <div class="client-cell-main">
                                                        {!! \App\Helpers\IconHelper::fromLegacy('fas fa-star', [
                                                            'class' => 'pin-star ' . (($row->is_pinned ?? false) ? 'pinned' : ''),
                                                            'data-eoi-id' => $row->eoi_id,
                                                            'title' => ($row->is_pinned ?? false) ? 'Unpin from top' : 'Pin to top',
                                                        ]) !!}
                                                        <div>
                                                            <a href="{{ $eoiPageUrl }}" class="lnk">{{ $clientName !== '' ? $clientName : '—' }}</a>
                                                            <div class="gsm-sm gsm-mut">{{ $row->crm_client_ref ?: $row->client_id }}</div>
                                                        </div>
                                                    </div>
                                                    <div class="eoi-comments-cell comment-cell-editable"
                                                        data-eoi-id="{{ $row->eoi_id }}"
                                                        title="Click to add or edit comment">
                                                        <span class="sheet-comment-text {{ $sheetComment === '' ? 'is-placeholder' : '' }}"
                                                              data-full-comment="{{ e($sheetComment) }}">{{ $sheetComment !== '' ? Str::limit($sheetComment, 80) : '' }}</span>
                                                        <span class="sheet-comment-hint">Click to edit</span>
                                                    </div>
                                                </td>
                                                <td data-sheet-col="alert" class="alert-cell {{ trim($sheetColClass('alert')) }}">
                                                    @if(!empty($alert['text']))
                                                        @php
                                                            $rowAlerts = is_array($row->alerts ?? null) ? $row->alerts : [];
                                                            $extraAlerts = array_values(array_filter(
                                                                array_slice($rowAlerts, 1),
                                                                fn ($extraAlert) => trim((string) ($extraAlert['text'] ?? '')) !== ''
                                                            ));
                                                            $extraCount = count($extraAlerts);
                                                        @endphp
                                                        <span class="gsm-pill {{ $alert['pill'] }}">{{ $alert['label'] }}</span>
                                                        <div class="gsm-sm">{{ $alert['text'] }}@if($extraCount > 0) <button type="button" class="eoi-alert-more" data-extra="{{ $extraCount }}" aria-expanded="false">+{{ $extraCount }} more</button>@endif</div>
                                                        @if($extraCount > 0)
                                                            <div class="eoi-alert-extra" hidden>
                                                                @foreach($extraAlerts as $extraAlert)
                                                                    <div class="gsm-sm">{{ $extraAlert['text'] }}</div>
                                                                @endforeach
                                                            </div>
                                                        @endif
                                                    @endif
                                                </td>
                                                <td data-sheet-col="eoi_ref" class="{{ trim($sheetColClass('eoi_ref')) }}">{{ \App\Support\EoiRoiSheetPresenter::eoiRefDisplay($row->EOI_number ?? null) }}</td>
                                                <td data-sheet-col="subclasses" class="{{ trim($sheetColClass('subclasses')) }}">{{ !empty($subclasses) ? implode(', ', $subclasses) : '—' }}</td>
                                                <td data-sheet-col="states" class="{{ trim($sheetColClass('states')) }}">{{ \App\Support\EoiRoiSheetPresenter::statesDisplay($states) ?: '—' }}</td>
                                                <td data-sheet-col="occupation" class="occ-cell {{ trim($sheetColClass('occupation')) }}">{{ $row->EOI_occupation ?: '—' }}</td>
                                                <td data-sheet-col="points" class="{{ trim($sheetColClass('points')) }}">
                                                    <b>{{ \App\Support\EoiRoiSheetPresenter::pointsDisplay($row->individual_points ?? null) }}</b>
                                                    @if(!empty($row->calculated_points))
                                                        <br><a class="gsm-pill r" style="text-decoration:none" href="{{ $eoiPageUrl }}">{{ \App\Support\EoiRoiSheetPresenter::calculatedPointsNote($row->calculated_points) }}</a>
                                                    @endif
                                                </td>
                                                <td data-sheet-col="submission" class="{{ trim($sheetColClass('submission')) }}">{{ $row->EOI_submission_date ? \Carbon\Carbon::parse($row->EOI_submission_date)->format('d/m/Y') : '—' }}</td>
                                                <td data-sheet-col="roi" class="roi-cell {{ trim($sheetColClass('roi')) }}">{{ \App\Support\EoiRoiSheetPresenter::roiDisplay($roi, data_get($row, 'roi_required')) }}</td>
                                                <td data-sheet-col="status" class="{{ trim($sheetColClass('status')) }}">
                                                    @if($status)
                                                        <span class="gsm-pill {{ \App\Support\EoiRoiSheetPresenter::statusPill($status) }}">{{ \App\Support\EoiRoiSheetPresenter::statusLabel($status) }}</span>
                                                    @else
                                                        —
                                                    @endif
                                                </td>
                                                <td data-sheet-col="workflow_stage" class="workflow-cell {{ trim($sheetColClass('workflow_stage')) }}">
                                                    <a href="{{ $workflowPageUrl }}" class="lnk">{{ $workflow['label'] }}</a>
                                                    @if(!empty($row->not_eligible))
                                                        <div><span class="gsm-pill r">Not eligible</span></div>
                                                    @endif
                                                </td>
                                                <td data-sheet-col="handling_office" class="{{ trim($sheetColClass('handling_office')) }}">{{ \App\Support\EoiRoiSheetPresenter::assigneeDisplay($row->handling_office_name ?? null) }}</td>
                                                <td data-sheet-col="migration_agent" class="{{ trim($sheetColClass('migration_agent')) }}">{{ \App\Support\EoiRoiSheetPresenter::assigneeDisplay($row->officer_agent_name ?? null) }}</td>
                                                <td data-sheet-col="person_assisting" class="{{ trim($sheetColClass('person_assisting')) }}">{{ \App\Support\EoiRoiSheetPresenter::assigneeDisplay($row->person_assisting_name ?? null) }}</td>
                                                <td data-sheet-col="follow_up" class="{{ trim($sheetColClass('follow_up')) }}">
                                                    <input class="inp sheet-field" type="date" data-eoi-id="{{ $row->eoi_id }}" data-client-id="{{ $row->client_id }}" data-field="follow_up" value="{{ $row->follow_up_input }}" aria-label="Follow-up for {{ $clientName !== '' ? $clientName : 'client' }}">
                                                </td>
                                                <td data-sheet-col="next_action" class="{{ trim($sheetColClass('next_action')) }}">
                                                    <input class="inp na sheet-field" type="text" data-eoi-id="{{ $row->eoi_id }}" data-client-id="{{ $row->client_id }}" data-field="next_action" value="{{ $row->next_action_display }}" aria-label="Next action for {{ $clientName !== '' ? $clientName : 'client' }}">
                                                </td>
                                            </tr>
                                        @endforeach
                                    @endif
                                </tbody>
                            </table>
                    </div>
                    @if($rows->hasPages())
                        <div class="gsm-pager card-footer">
                            {!! $rows->appends(\Request::except('page'))->render() !!}
                        </div>
                    @endif
                </section>
            </main>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
jQuery(document).ready(function($) {
    var $scrollContainer = $('#table-scroll-container');

    $scrollContainer.on('wheel', function(e) {
        if (e.shiftKey && e.originalEvent.deltaY && this.scrollWidth > this.clientWidth) {
            e.preventDefault();
            this.scrollLeft += e.originalEvent.deltaY;
        }
    });

    $('#per_page').on('change', function() {
        var currentUrl = new URL(window.location.href);
        currentUrl.searchParams.set('per_page', $(this).val());
        currentUrl.searchParams.delete('page');
        window.location.href = currentUrl.toString();
    });

    $('#chips').on('click', 'button', function() {
        $('#chip').val($(this).data('chip'));
        $('#stage').val('');
        $('#filterForm').submit();
    });

    $('#stage').on('change', function() {
        var stageLabel = $(this).find('option:selected').text();
        if (stageLabel === 'File Closed') {
            $('#chip').val('closed');
        } else if ($('#chip').val() === 'closed') {
            $('#chip').val('active');
        }
    });

    $('#filterForm select').on('change', function() {
        $('#filterForm').submit();
    });

    $('#search').on('change', function() {
        $('#filterForm').submit();
    });

    $('#search').on('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            $('#filterForm').submit();
        }
    });

    $('.sortable').on('click', function() {
        var sortField = $(this).data('sort');
        var currentSort = '{{ request("sort") }}';
        var currentDirection = '{{ request("direction", "desc") }}';
        var newDirection = 'desc';
        if (currentSort === sortField && currentDirection === 'desc') {
            newDirection = 'asc';
        }
        var currentUrl = new URL(window.location.href);
        currentUrl.searchParams.set('sort', sortField);
        currentUrl.searchParams.set('direction', newDirection);
        currentUrl.searchParams.delete('page');
        window.location.href = currentUrl.toString();
    });

    function visibleSheetColumns() {
        var columns = [];
        $('input[name="sheet_column"]:checked').each(function() {
            columns.push(String($(this).val() || ''));
        });
        return columns;
    }

    function applySheetColumnVisibility() {
        var visible = visibleSheetColumns();
        $('#eoi-roi-sheet-table [data-sheet-col]').each(function() {
            var column = String($(this).attr('data-sheet-col') || '');
            if (column === 'num' || column === 'client') {
                $(this).removeClass('eoi-sheet-col-hidden');
                return;
            }
            $(this).toggleClass('eoi-sheet-col-hidden', visible.indexOf(column) === -1);
        });
        var total = $('input[name="sheet_column"]').length;
        var checked = visible.length;
        $('#sheetColumnVisibleCount').text(checked);
        $('#sheetToggleAllColumns').prop('checked', checked === total && total > 0);
        $('#sheetToggleAllColumns').prop('indeterminate', checked > 0 && checked < total);
        $('#eoi-roi-sheet-table td[colspan]').attr('colspan', 2 + checked);
    }

    var sheetColumnSaveInFlight = false;
    var sheetColumnSavePending = false;

    function saveSheetColumnPreferences() {
        if (sheetColumnSaveInFlight) {
            sheetColumnSavePending = true;
            return;
        }
        sheetColumnSaveInFlight = true;
        $.ajax({
            url: '{{ route('clients.sheets.eoi-roi.columns') }}',
            method: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                visible_columns: visibleSheetColumns()
            },
            complete: function() {
                sheetColumnSaveInFlight = false;
                if (sheetColumnSavePending) {
                    sheetColumnSavePending = false;
                    saveSheetColumnPreferences();
                }
            }
        });
    }

    $('#sheetColumnToggleBtn').on('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        var open = !$('#sheetColumnDropdown').hasClass('show');
        $('#sheetColumnDropdown').toggleClass('show', open);
        $(this).attr('aria-expanded', open ? 'true' : 'false');
    });

    $(document).on('click', function(e) {
        if (!$(e.target).closest('.sheet-column-toggle').length) {
            $('#sheetColumnDropdown').removeClass('show');
            $('#sheetColumnToggleBtn').attr('aria-expanded', 'false');
        }
    });

    $('#sheetToggleAllColumns').on('change', function() {
        $('input[name="sheet_column"]').prop('checked', $(this).is(':checked'));
        applySheetColumnVisibility();
        saveSheetColumnPreferences();
    });

    $(document).on('change', 'input[name="sheet_column"]', function() {
        applySheetColumnVisibility();
        saveSheetColumnPreferences();
    });

    applySheetColumnVisibility();

    $(document).on('click', '.eoi-alert-more', function(e) {
        e.preventDefault();
        e.stopPropagation();
        var $button = $(this);
        var $extra = $button.closest('.alert-cell').find('.eoi-alert-extra');
        var expanded = $button.attr('aria-expanded') === 'true';
        $extra.prop('hidden', expanded);
        $button.attr('aria-expanded', expanded ? 'false' : 'true');
        $button.text(expanded ? ('+' + String($button.data('extra') || $extra.children().length) + ' more') : 'less');
    });

    function syncClientSheetFields(clientId, field, value) {
        $('.sheet-field[data-client-id="' + clientId + '"][data-field="' + field + '"]').val(value);
    }

    function saveSheetField($field) {
        var eoiId = $field.data('eoi-id');
        var clientId = $field.data('client-id');
        var field = $field.data('field');
        var value = $field.val();
        if (!eoiId || !field) return;
        $field.prop('disabled', true);
        $.ajax({
            url: '{{ url('/clients/sheets/eoi-roi') }}/' + encodeURIComponent(String(eoiId)) + '/sheet-field',
            method: 'POST',
            data: { field: field, value: value, _token: '{{ csrf_token() }}' },
            success: function(response) {
                $field.prop('disabled', false);
                if (response.success) {
                    syncClientSheetFields(clientId, field, response.value ?? value);
                    if (typeof iziToast !== 'undefined') {
                        iziToast.success({ title: 'Saved', message: response.message || 'Saved', position: 'topRight', timeout: 2000 });
                    }
                } else if (typeof iziToast !== 'undefined') {
                    iziToast.error({ title: 'Error', message: response.message || 'Could not save', position: 'topRight' });
                }
            },
            error: function(xhr) {
                $field.prop('disabled', false);
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not save.';
                if (typeof iziToast !== 'undefined') {
                    iziToast.error({ title: 'Error', message: msg, position: 'topRight' });
                }
            }
        });
    }

    $(document).on('change', '.sheet-field', function() {
        saveSheetField($(this));
    });

    $(document).on('keydown', '.sheet-field[data-field="next_action"]', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            $(this).trigger('change');
        }
    });

    var eoiTable = document.getElementById('eoi-roi-sheet-table');
    var activeCommentEditor = null;

    function truncateCommentText(text, maxLen) {
        text = text || '';
        return text.length <= maxLen ? text : text.substring(0, maxLen) + '…';
    }

    function renderCommentDisplay($cell, comment) {
        $cell.find('.sheet-comment-edit').remove();
        var $text = $cell.find('.sheet-comment-text');
        comment = comment || '';
        $text.show().removeClass('is-editing').attr('data-full-comment', comment);
        if (comment === '') {
            $text.addClass('is-placeholder').text('');
        } else {
            $text.removeClass('is-placeholder').text(truncateCommentText(comment, 80));
        }
        $cell.find('.sheet-comment-hint').show();
        $cell.removeClass('is-editing-comment');
    }

    function closeCommentEditor(save) {
        if (!activeCommentEditor) return;
        var state = activeCommentEditor;
        activeCommentEditor = null;
        if (save && state.$textarea && state.$textarea.length) {
            saveCommentFromEditor(state);
            return;
        }
        renderCommentDisplay(state.$cell, state.originalComment);
    }

    function saveCommentFromEditor(state) {
        var $cell = state.$cell;
        var $textarea = state.$textarea;
        var newComment = $.trim($textarea.val());
        var originalComment = state.originalComment || '';
        if (newComment === originalComment) {
            renderCommentDisplay($cell, originalComment);
            return;
        }
        $textarea.prop('disabled', true);
        $.ajax({
            url: '{{ url('/clients/sheets/eoi-roi') }}/' + encodeURIComponent(String($cell.data('eoi-id'))) + '/comment',
            method: 'POST',
            data: { comment: newComment, _token: '{{ csrf_token() }}' },
            success: function(response) {
                if (response.success) {
                    renderCommentDisplay($cell, response.comment || '');
                    if (typeof iziToast !== 'undefined') {
                        iziToast.success({ title: 'Saved', message: response.message || 'Comment saved', position: 'topRight', timeout: 2000 });
                    }
                } else {
                    $textarea.prop('disabled', false).focus();
                    if (typeof iziToast !== 'undefined') {
                        iziToast.error({ title: 'Error', message: response.message || 'Could not save comment', position: 'topRight' });
                    }
                }
            },
            error: function(xhr) {
                $textarea.prop('disabled', false).focus();
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not save comment.';
                if (typeof iziToast !== 'undefined') {
                    iziToast.error({ title: 'Error', message: msg, position: 'topRight' });
                }
            }
        });
    }

    function openCommentEditor($cell) {
        if ($cell.hasClass('is-editing-comment')) return;
        if (activeCommentEditor && !activeCommentEditor.$cell.is($cell)) {
            closeCommentEditor(true);
        }
        var $text = $cell.find('.sheet-comment-text');
        var originalComment = $text.attr('data-full-comment') || '';
        $cell.addClass('is-editing-comment');
        $cell.find('.sheet-comment-hint').hide();
        $text.hide();
        var $textarea = $('<textarea class="sheet-comment-edit" rows="3"></textarea>');
        $textarea.val(originalComment);
        $cell.append($textarea);
        activeCommentEditor = { $cell: $cell, $textarea: $textarea, originalComment: originalComment };
        $textarea.focus();
        $textarea.on('keydown', function(e) {
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeCommentEditor(false); }
            else if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); e.stopPropagation(); closeCommentEditor(true); }
        });
        $textarea.on('blur', function() {
            var editorState = activeCommentEditor;
            setTimeout(function() {
                if (editorState && activeCommentEditor === editorState && editorState.$cell.is($cell)) {
                    closeCommentEditor(true);
                }
            }, 150);
        });
        $textarea.on('mousedown click', function(e) { e.stopPropagation(); });
    }

    if (eoiTable) {
        eoiTable.addEventListener('click', function(e) {
            if (!e.target.closest('.sheet-comment-edit')) {
                var commentCell = e.target.closest('.comment-cell-editable');
                if (commentCell) {
                    e.preventDefault();
                    e.stopPropagation();
                    openCommentEditor($(commentCell));
                    return;
                }
            }

            var star = e.target.closest('.pin-star');
            if (!star) return;

            e.preventDefault();
            e.stopPropagation();

            var $star = $(star);
            var eoiId = $star.data('eoi-id');

            if (!eoiId) {
                if (typeof iziToast !== 'undefined') {
                    iziToast.warning({ title: 'Error', message: 'Cannot pin: missing data', position: 'topRight' });
                }
                return;
            }

            $star.css('pointer-events', 'none');

            $.ajax({
                url: '{{ url("/clients/sheets/eoi-roi") }}/' + eoiId + '/toggle-pin',
                method: 'POST',
                data: {
                    _token: '{{ csrf_token() }}'
                },
                success: function(response) {
                    if (response.success) {
                        $star.toggleClass('pinned');
                        $star.attr('title', response.is_pinned ? 'Unpin from top' : 'Pin to top');
                        if (typeof iziToast !== 'undefined') {
                            iziToast.success({
                                title: 'Success',
                                message: response.message,
                                position: 'topRight',
                                timeout: 2000
                            });
                        }
                        setTimeout(function() {
                            window.location.reload();
                        }, 500);
                    } else {
                        if (typeof iziToast !== 'undefined') {
                            iziToast.error({
                                title: 'Error',
                                message: response.message || 'Failed to update pin status',
                                position: 'topRight'
                            });
                        }
                        $star.css('pointer-events', 'auto');
                    }
                },
                error: function(xhr) {
                    if (typeof iziToast !== 'undefined') {
                        iziToast.error({
                            title: 'Error',
                            message: 'Failed to update pin status. Please try again.',
                            position: 'topRight'
                        });
                    }
                    $star.css('pointer-events', 'auto');
                }
            });
        }, true);
    }
});
</script>
@endpush
