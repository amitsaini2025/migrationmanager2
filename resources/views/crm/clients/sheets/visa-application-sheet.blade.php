@extends('layouts.crm_client_detail')
@section('title', ($config['title'] ?? 'Visa Application Sheet') . ' - ' . ($tabConfig['title'] ?? 'Ongoing'))

@section('styles')
<link rel="stylesheet" href="{{ asset('css/listing-container.css') }}">
<link rel="stylesheet" href="{{ asset('css/listing-pagination.css') }}">
<style>
.gsm{background:linear-gradient(135deg,#f5f7fa 0%,#c3cfe2 100%);border-radius:10px;padding:28px 32px 40px;min-height:78vh;font-size:14.5px;line-height:1.5;color:#343a40;min-width:0}
.gsm *,.gsm-dialog *{box-sizing:border-box}.gsm h1,.gsm h2,.gsm h3,.gsm p{margin:0}
.gsm-head{display:flex;flex-wrap:wrap;gap:12px;align-items:center;border-bottom:2px solid #d5d9e0;padding-bottom:16px;margin-bottom:22px}.gsm h1{font-size:25px;font-weight:700;display:flex;gap:10px;align-items:center}
.gsm-card{background:#fff;border:1px solid #e3e6eb;border-radius:8px;box-shadow:0 2px 8px #0000000f;padding:20px;margin-bottom:20px;min-width:0}
.gsm-row{display:flex;flex-wrap:wrap;gap:10px;align-items:center}.gsm-right{margin-left:auto}.gsm-mut{color:#626b74}.gsm-sm{font-size:13px}
.gsm button,.gsm .btn,.gsm-dialog button{font:600 14px "Segoe UI",system-ui,sans-serif;border:1px solid #ced4da;border-radius:6px;background:#fff;color:#495057;padding:8px 15px;min-height:38px;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:6px}
.gsm button:hover:not(:disabled),.gsm .btn:hover{filter:brightness(.96)}.gsm button:disabled{opacity:.5;cursor:not-allowed}
.gsm .b-main{background:linear-gradient(135deg,#667eea,#764ba2);border-color:transparent;color:#fff}
.gsm a.lnk{color:#2f62d9;font-weight:600;text-decoration:none}.gsm a.lnk:hover{text-decoration:underline}
.gsm :focus-visible{outline:3px solid #667eea;outline-offset:2px}
.gsm label.f{display:block;font-size:13px;font-weight:600;color:#495057}.gsm label.f input,.gsm label.f select,.gsm .inp{display:block;width:100%;min-height:40px;border:1px solid #dde1ea;border-radius:5px;background:#fdfdff;padding:8px 11px;font:400 14.5px "Segoe UI",system-ui,sans-serif;color:#343a40;margin-top:5px}
.gsm-ga{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px}
.gsm-scroll{overflow-x:auto}.gsm table{width:100%;border-collapse:collapse}.gsm th{background:linear-gradient(135deg,#f8f9fa,#e9ecef);text-align:left;font-size:12.5px;font-weight:700;text-transform:uppercase;letter-spacing:.03em;padding:13px 11px;border-bottom:2px solid #dee2e6;white-space:nowrap}.gsm td{padding:12px 11px;border-bottom:1px solid #edf0f3;vertical-align:top}.gsm .n{text-align:right}
.gsm-pill{display:inline-block;border-radius:99px;padding:3px 11px;font-size:12.5px;font-weight:700;background:#e9ecef;color:#495057;white-space:nowrap}.gsm-pill.solid{background:#3f73e6;color:#fff}.gsm-pill.g{background:#d9f0de;color:#1d6a2c}.gsm-pill.a{background:#fdf0cd;color:#7d5700}.gsm-pill.r{background:#f9dcd7;color:#a32f1e}.gsm-pill.b{background:#dfe8fd;color:#2750b8}
.gsm-chips-row{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:16px 0 0}.gsm-chips{display:flex;flex-wrap:wrap;gap:7px;margin:0}.gsm-chips-row #resetFilters{margin-left:auto;flex:none;white-space:nowrap}.gsm .gsm-chips [aria-pressed=true]{background:linear-gradient(135deg,#667eea,#764ba2);border-color:transparent;color:#fff}.gsm-sheet .inp{min-height:36px;margin:0;padding:5px 8px;font-size:14px}.gsm-sheet select.inp{min-width:118px}.gsm-sheet input[type=date].inp{min-width:138px}.gsm-sheet input.na{min-width:170px}.gsm-sheet tbody tr:hover{background:#f8faff}
.gsm-num{color:#626b74;text-align:right;width:44px}
@media(max-width:760px){.gsm{padding:18px 14px}.gsm-card{padding:15px}}
.gsm .per-page-control{flex-wrap:nowrap;align-items:center;white-space:nowrap}
.gsm .per-page-select{width:auto;display:inline-block;margin:0 0 0 8px;min-height:38px}
.sheet-tabs{display:flex;flex-wrap:wrap;gap:8px}
.sheet-tab{display:inline-flex;align-items:center;padding:8px 14px;border:1px solid #ced4da;border-radius:6px;background:#fff;color:#495057;font-weight:600;text-decoration:none}
.sheet-tab.active{background:linear-gradient(135deg,#667eea,#764ba2);border-color:transparent;color:#fff}
.visa-tabs-row{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:16px}
.visa-sheet-page .pin-star{width:18px;height:18px;cursor:pointer;color:#cbd5e0;transition:color .2s ease,transform .2s ease;vertical-align:middle}
.visa-sheet-page .pin-star:hover{color:#f59e0b;transform:scale(1.2)}
.visa-sheet-page .pin-star.pinned{color:#f59e0b;filter:drop-shadow(0 0 4px rgba(245,158,11,.35))}
.visa-sheet-page .comment-cell .sheet-comment-text{max-height:3.6em;overflow:hidden;text-overflow:ellipsis;white-space:pre-wrap;word-break:break-word;display:block}
.visa-sheet-page .comment-cell-editable{cursor:text;min-width:160px;max-width:300px}
.visa-sheet-page .comment-cell-editable .sheet-comment-text:not(.is-editing){padding:6px 8px;background:#f8fafc;box-shadow:inset 0 0 0 1px #e2e8f0;border-radius:4px}
.visa-sheet-page .comment-cell-editable .sheet-comment-text.is-placeholder{color:#94a3b8;font-style:italic}
.visa-sheet-page .comment-cell-editable .sheet-comment-edit{width:100%;min-width:130px;min-height:72px;font-size:12px;line-height:1.4;padding:6px 8px;border:1px solid #3b82f6;border-radius:4px;resize:vertical}
.visa-sheet-page .comment-cell-editable .sheet-comment-hint{display:block;font-size:10px;color:#64748b;margin-top:2px}
.visa-sheet-page .visa-expiry-within-week{color:#dc2626;font-weight:700}
.visa-sheet-page .checklist-status-select{min-width:140px}
.gsm-pager{margin-top:16px}
.gsm-pager .pagination{display:flex;list-style:none;padding:0;margin:0;justify-content:center;flex-wrap:wrap;gap:3px}
#visa-table-scroll{max-height:calc(100vh - 280px);min-height:320px;overflow:auto}
#visa-sheet-table{width:max-content;min-width:100%}
#visa-sheet-table thead th{position:sticky;top:0;z-index:11}
.visa-sheet-col-hidden{display:none !important}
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
    $sheetRoute = $config['route'] ?? 'clients.sheets.visa-type';
    $sheetRouteParams = ['visaType' => $visaType];
    $activeChip = (string) request('chip', '');
    $sortBy = (string) request('sort_by', '');
    $tabLinkQuery = request()->except('tab');
    if (! empty($sheetChipWasDefaulted)) {
        unset($tabLinkQuery['chip']);
    }
    $sheetToggleableColumns = $sheetToggleableColumns ?? \App\Support\VisaApplicationSheetPresenter::toggleableTableColumns();
    $sheetVisibleColumns = $sheetVisibleColumns ?? array_keys($sheetToggleableColumns);
    $emptyColspan = 2 + count($sheetVisibleColumns);
    $sheetColClass = function (string $column) use ($sheetVisibleColumns): string {
        return \App\Support\VisaApplicationSheetPresenter::isTableColumnVisible($column, $sheetVisibleColumns)
            ? ''
            : ' visa-sheet-col-hidden';
    };
@endphp
<div class="listing-container visa-sheet-page">
    <section class="listing-section" style="padding-top: 16px;">
        <div class="listing-section-body">
            <main class="gsm">
                <div class="gsm-head">
                    <h1>
                        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2M3 9h18M3 15h18M12 3v18"/></svg>
                        {{ $config['title'] ?? 'Visa Application Sheet' }}
                    </h1>
                </div>

                <div class="visa-tabs-row">
                    <span class="gsm-sm" style="font-weight:700;color:#374151;">Tabs:</span>
                    <div class="sheet-tabs">
                        @foreach(['ongoing' => 'Ongoing', 'lodged' => 'Lodged', 'checklist' => 'Checklist', 'discontinue' => 'Discontinue'] as $t => $label)
                            <a href="{{ route($sheetRoute, array_merge($sheetRouteParams, $tabLinkQuery, ['tab' => $t])) }}"
                               class="sheet-tab {{ $tab === $t ? 'active' : '' }}">
                                {{ $label }}
                            </a>
                        @endforeach
                    </div>
                </div>

                <section class="gsm-card">
                    <form action="{{ route($sheetRoute, $sheetRouteParams) }}" method="get" id="filterForm">
                        <input type="hidden" name="tab" value="{{ $tab }}">
                        <input type="hidden" name="per_page" value="{{ $perPage }}">
                        <input type="hidden" name="chip" id="chip" value="{{ $activeChip }}">
                        <div class="gsm-ga">
                            <label class="f" for="search">Search
                                <input id="search" name="search" type="search" value="{{ request('search') }}" placeholder="Name, ID, TRN, reference">
                            </label>
                            <label class="f" for="current_stage">Stage
                                <select id="current_stage" name="current_stage">
                                    <option value="">All stages</option>
                                    @foreach($currentStages as $val => $lbl)
                                        <option value="{{ $val }}" {{ (string) request('current_stage') === (string) $val ? 'selected' : '' }}>{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="f" for="visa_subclass">Visa subclass
                                <select id="visa_subclass" name="visa_subclass">
                                    <option value="">All subclasses</option>
                                    @foreach($visaSubclasses as $subclass)
                                        <option value="{{ $subclass }}" {{ request('visa_subclass') === $subclass ? 'selected' : '' }}>{{ $subclass }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="f" for="nominating_state">Nominating state
                                <select id="nominating_state" name="nominating_state">
                                    <option value="">All states</option>
                                    @foreach($nominatingStates as $state)
                                        <option value="{{ $state }}" {{ request('nominating_state') === $state ? 'selected' : '' }}>{{ $state }}</option>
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
                                    @foreach($assignees as $officer)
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
                            <label class="f" for="sort_by">Sort by
                                <select id="sort_by" name="sort_by">
                                    <option value="">Default</option>
                                    @foreach($sheetSortOptions as $sortKey => $sortLabel)
                                        <option value="{{ $sortKey }}" {{ $sortBy === $sortKey ? 'selected' : '' }}>{{ $sortLabel }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                        <div class="gsm-chips-row">
                            <div class="gsm-chips" id="chips">
                                @foreach($sheetChips as $chipKey => $chip)
                                    <button type="button" data-chip="{{ $chipKey }}" aria-pressed="{{ $activeChip === $chipKey ? 'true' : 'false' }}">{{ \App\Support\VisaApplicationSheetPresenter::chipText($chip['label'], (int) $chip['count']) }}</button>
                                @endforeach
                            </div>
                            <a href="{{ route($sheetRoute, array_merge($sheetRouteParams, ['tab' => $tab, 'clear_filters' => 1])) }}" class="btn" id="resetFilters">Reset</a>
                        </div>
                    </form>
                </section>

                <section class="gsm-card">
                    @if($setupRequired ?? false)
                        <div class="gsm-note" style="margin-bottom:14px;">
                            <strong>Setup required:</strong> Run migrations to enable this sheet. Until then, the 4 tabs and filters are visible but no data will load.
                        </div>
                    @endif
                    <div class="gsm-row" style="margin-bottom:12px">
                        <b>{{ \App\Support\VisaApplicationSheetPresenter::listingCount((int) $rows->total()) }}</b>
                        <span class="gsm-mut gsm-sm">Person responsible, follow-up and next action can be edited in the sheet.</span>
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
                            <label for="visa_per_page" class="gsm-sm gsm-mut">Show:</label>
                            <select name="per_page" id="visa_per_page" class="inp per-page-select">
                                @foreach([10, 25, 50, 100, 200] as $opt)
                                    <option value="{{ $opt }}" {{ $perPage == $opt ? 'selected' : '' }}>{{ $opt }}/page</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="gsm-scroll gsm-sheet" id="visa-table-scroll">
                        <table id="visa-sheet-table">
                            <thead>
                                <tr>
                                    <th class="n" data-sheet-col="num">#</th>
                                    <th data-sheet-col="client">Client</th>
                                    <th data-sheet-col="alert" class="{{ trim($sheetColClass('alert')) }}">Alert</th>
                                    <th data-sheet-col="visa" class="{{ trim($sheetColClass('visa')) }}">Visa</th>
                                    <th data-sheet-col="nomination" class="{{ trim($sheetColClass('nomination')) }}">Nomination</th>
                                    <th data-sheet-col="lodge_by" class="{{ trim($sheetColClass('lodge_by')) }}">Lodge by</th>
                                    <th data-sheet-col="visa_lodged" class="{{ trim($sheetColClass('visa_lodged')) }}">Visa lodged</th>
                                    <th data-sheet-col="information_request" class="{{ trim($sheetColClass('information_request')) }}">Information request</th>
                                    <th data-sheet-col="decision" class="{{ trim($sheetColClass('decision')) }}">Decision</th>
                                    <th data-sheet-col="workflow_stage" class="{{ trim($sheetColClass('workflow_stage')) }}">Workflow stage</th>
                                    <th data-sheet-col="handling_office" class="{{ trim($sheetColClass('handling_office')) }}">Handling office</th>
                                    <th data-sheet-col="migration_agent" class="{{ trim($sheetColClass('migration_agent')) }}">Migration agent</th>
                                    <th data-sheet-col="person_responsible" class="{{ trim($sheetColClass('person_responsible')) }}">Person responsible</th>
                                    <th data-sheet-col="person_assisting" class="{{ trim($sheetColClass('person_assisting')) }}">Person assisting</th>
                                    <th data-sheet-col="follow_up" class="{{ trim($sheetColClass('follow_up')) }}">Follow-up</th>
                                    <th data-sheet-col="next_action" class="{{ trim($sheetColClass('next_action')) }}">Next action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @if($rows->isEmpty())
                                    <tr>
                                        <td colspan="{{ $emptyColspan }}" class="text-center text-muted py-4">
                                            No {{ $config['title'] ?? $visaType }} records found for this tab.
                                        </td>
                                    </tr>
                                @else
                                    @foreach($rows as $row)
                                        @php
                                            $isLead = !empty($row->is_lead);
                                            $encodedId = base64_encode(convert_uuencode((string)(int) $row->client_id));
                                            $detailUrl = route('clients.detail', [
                                                'client_id' => $encodedId,
                                                'client_unique_matter_ref_no' => $row->client_unique_matter_no ?? '',
                                            ]);
                                            $workflowUrl = route('clients.detail', [
                                                'client_id' => $encodedId,
                                                'client_unique_matter_ref_no' => $row->client_unique_matter_no ?? '',
                                                'tab' => 'workflow',
                                            ]);
                                            $matterId = $row->matter_internal_id ?? '';
                                            $clientName = trim(($row->first_name ?? '') . ' ' . ($row->last_name ?? ''));
                                            $alert = $row->sheet_alert ?? ['label' => '', 'pill' => '', 'text' => '', 'extra' => 0];
                                            $decision = $row->sheet_decision ?? ['label' => '', 'pill' => '', 'date' => ''];
                                            $canEditRow = ! $isLead && ! empty($matterId);
                                        @endphp
                                        <tr>
                                            <td class="gsm-num" data-sheet-col="num">{{ ($rows->firstItem() ?? 1) + $loop->index }}</td>
                                            <td data-sheet-col="client">
                                                <a href="{{ $detailUrl }}" class="lnk">{{ $clientName !== '' ? $clientName : '—' }}</a>
                                                <div class="gsm-sm gsm-mut">{{ $row->crm_ref ?? '—' }}</div>
                                            </td>
                                            <td data-sheet-col="alert" class="{{ trim($sheetColClass('alert')) }}">
                                                @if(($alert['text'] ?? '') !== '')
                                                    <span class="gsm-pill {{ $alert['pill'] }}">{{ $alert['label'] }}</span>
                                                    <div class="gsm-sm">{{ $alert['text'] }}@if(($alert['extra'] ?? 0) > 0) <span class="gsm-mut">+{{ $alert['extra'] }} more</span>@endif</div>
                                                @else
                                                    –
                                                @endif
                                            </td>
                                            <td data-sheet-col="visa" class="{{ trim($sheetColClass('visa')) }}">{{ $row->sheet_visa ?? 'Not set' }}</td>
                                            <td data-sheet-col="nomination" class="{{ trim($sheetColClass('nomination')) }}">
                                                <span class="gsm-pill {{ $row->sheet_nomination_pill ?? '' }}">{{ $row->sheet_nomination ?? 'Not decided' }}</span>
                                                @if(!empty($row->sheet_nomination_detail))
                                                    <div class="gsm-sm gsm-mut">{{ $row->sheet_nomination_detail }}</div>
                                                @endif
                                            </td>
                                            <td data-sheet-col="lodge_by" class="{{ trim($sheetColClass('lodge_by')) }}">
                                                {{ $row->sheet_lodge_by_display ?? '–' }}
                                                @if(!empty($row->sheet_lodge_by_in_days))
                                                    <div class="gsm-sm">{{ $row->sheet_lodge_by_in_days }}</div>
                                                @endif
                                            </td>
                                            <td data-sheet-col="visa_lodged" class="{{ trim($sheetColClass('visa_lodged')) }}">
                                                {{ $row->sheet_visa_lodged_display ?? '–' }}
                                                @if(!empty($row->sheet_trn))
                                                    <div class="gsm-sm gsm-mut">{{ $row->sheet_trn }}</div>
                                                @endif
                                            </td>
                                            <td data-sheet-col="information_request" class="{{ trim($sheetColClass('information_request')) }}">
                                                @forelse(($row->sheet_open_requests ?? []) as $openRequest)
                                                    <div>
                                                        <span class="gsm-pill {{ $openRequest['pill'] }}">{{ $openRequest['from'] }}</span>
                                                        <div class="gsm-sm">{{ $openRequest['due'] }}</div>
                                                    </div>
                                                @empty
                                                    @if(($row->sheet_past_requests ?? 0) > 0)
                                                        <span class="gsm-sm gsm-mut">None open, {{ $row->sheet_past_requests }} past</span>
                                                    @else
                                                        –
                                                    @endif
                                                @endforelse
                                            </td>
                                            <td data-sheet-col="decision" class="{{ trim($sheetColClass('decision')) }}">
                                                @if(($decision['label'] ?? '') !== '')
                                                    <span class="gsm-pill {{ $decision['pill'] }}">{{ $decision['label'] }}</span>
                                                    @if(($decision['date'] ?? '') !== '')
                                                        <div class="gsm-sm gsm-mut">{{ $decision['date'] }}</div>
                                                    @endif
                                                @else
                                                    –
                                                @endif
                                            </td>
                                            <td data-sheet-col="workflow_stage" class="{{ trim($sheetColClass('workflow_stage')) }}">
                                                <a href="{{ $workflowUrl }}" class="lnk">{{ $row->application_stage ?? '—' }}</a>
                                            </td>
                                            <td data-sheet-col="handling_office" class="{{ trim($sheetColClass('handling_office')) }}">{{ $row->sheet_office ?? 'Not set' }}</td>
                                            <td data-sheet-col="migration_agent" class="{{ trim($sheetColClass('migration_agent')) }}">{{ $row->sheet_agent ?? 'Not set' }}</td>
                                            <td data-sheet-col="person_responsible" class="{{ trim($sheetColClass('person_responsible')) }}">
                                                @if($canEditRow)
                                                    <select class="inp sheet-field" data-client-id="{{ $row->client_id }}" data-matter-id="{{ $matterId }}" data-field="person_responsible" aria-label="Person responsible for {{ $clientName }}">
                                                        <option value="">Unassigned</option>
                                                        @foreach($sheetOfficers as $officer)
                                                            <option value="{{ $officer->id }}" {{ (string) ($row->sheet_person_responsible_id ?? '') === (string) $officer->id ? 'selected' : '' }}>{{ trim($officer->first_name.' '.$officer->last_name) }}</option>
                                                        @endforeach
                                                    </select>
                                                @else
                                                    {{ $row->sheet_person_responsible ?? 'Not set' }}
                                                @endif
                                            </td>
                                            <td data-sheet-col="person_assisting" class="{{ trim($sheetColClass('person_assisting')) }}">{{ $row->sheet_person_assisting ?? 'Not set' }}</td>
                                            <td data-sheet-col="follow_up" class="{{ trim($sheetColClass('follow_up')) }}">
                                                @if($canEditRow)
                                                    <input class="inp sheet-field" type="date" data-client-id="{{ $row->client_id }}" data-matter-id="{{ $matterId }}" data-field="follow_up" value="{{ $row->sheet_follow_up ?? '' }}" aria-label="Follow-up for {{ $clientName }}">
                                                @else
                                                    {{ !empty($row->sheet_follow_up) ? \Carbon\Carbon::parse($row->sheet_follow_up)->format('d/m/Y') : '–' }}
                                                @endif
                                            </td>
                                            <td data-sheet-col="next_action" class="{{ trim($sheetColClass('next_action')) }}">
                                                @if($canEditRow)
                                                    <input class="inp na sheet-field" type="text" data-client-id="{{ $row->client_id }}" data-matter-id="{{ $matterId }}" data-field="next_action" value="{{ $row->sheet_next_action ?? '' }}" aria-label="Next action for {{ $clientName }}">
                                                @else
                                                    {{ ($row->sheet_next_action ?? '') !== '' ? $row->sheet_next_action : '–' }}
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                @endif
                            </tbody>
                        </table>
                    </div>
                    @if($rows->hasPages())
                        <div class="gsm-pager">
                            {!! $rows->appends(array_merge(request()->except('page'), ['tab' => $tab]))->render() !!}
                        </div>
                    @endif
                </section>
            </main>
        </div>
    </section>
</div>

@if($tab === 'checklist')
    @include('crm.clients.partials.sheet-email-reminder-modal')
    @include('crm.clients.partials.sheet-sms-reminder-modal')
@endif
@endsection

@push('scripts')
<script>
jQuery(document).ready(function($) {
    $('#visa_per_page').on('change', function() {
        var u = new URL(window.location.href);
        u.searchParams.set('per_page', $(this).val());
        u.searchParams.delete('page');
        window.location.href = u.toString();
    });
    $('#filterForm select').on('change', function() {
        $('#filterForm').submit();
    });
    $('#search').on('change', function() {
        $('#filterForm').submit();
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
        $('#visa-sheet-table [data-sheet-col]').each(function() {
            var column = String($(this).attr('data-sheet-col') || '');
            if (column === 'num' || column === 'client') {
                $(this).removeClass('visa-sheet-col-hidden');
                return;
            }
            $(this).toggleClass('visa-sheet-col-hidden', visible.indexOf(column) === -1);
        });
        var total = $('input[name="sheet_column"]').length;
        var checked = visible.length;
        $('#sheetColumnVisibleCount').text(checked);
        $('#sheetToggleAllColumns').prop('checked', checked === total && total > 0);
        $('#sheetToggleAllColumns').prop('indeterminate', checked > 0 && checked < total);
        $('#visa-sheet-table td[colspan]').attr('colspan', 2 + checked);
    }
    function saveSheetColumnPreferences() {
        $.ajax({
            url: '{{ route('clients.sheets.visa-application.columns') }}',
            method: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                visible_columns: visibleSheetColumns()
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

    $('#chips').on('click', 'button', function() {
        var chip = String($(this).data('chip') || '');
        var current = String($('#chip').val() || '');
        if (chip === 'active') {
            $('#chip').val('active');
        } else if (current === chip) {
            $('#chip').val('');
        } else {
            $('#chip').val(chip);
        }
        $('#filterForm').submit();
    });

    function saveSheetField($field) {
        var clientId = $field.data('client-id');
        var matterId = $field.data('matter-id');
        var field = $field.data('field');
        if (!clientId || !matterId || !field) {
            return;
        }
        $field.prop('disabled', true);
        $.ajax({
            url: '{{ route('clients.sheets.visa-application.sheet-field') }}',
            method: 'POST',
            data: {
                client_id: clientId,
                matter_internal_id: matterId,
                field: field,
                value: $field.val(),
                _token: '{{ csrf_token() }}'
            },
            success: function(response) {
                $field.prop('disabled', false);
                if (response.success && typeof iziToast !== 'undefined') {
                    iziToast.success({ title: 'Saved', message: response.message || 'Saved', position: 'topRight', timeout: 2000 });
                } else if (!response.success && typeof iziToast !== 'undefined') {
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

    var visaTable = document.getElementById('visa-sheet-table');
    if (visaTable) {
        visaTable.addEventListener('click', function(e) {
            var emailBtn = e.target.closest('.checklist-email-reminder-btn');
            if (emailBtn) {
                e.preventDefault();
                e.stopPropagation();
                if (typeof openSheetEmailReminder === 'function') {
                    openSheetEmailReminder($(emailBtn));
                }
                return;
            }
            var smsBtn = e.target.closest('.checklist-sms-reminder-btn');
            if (smsBtn) {
                e.preventDefault();
                e.stopPropagation();
                if (typeof openSheetSmsReminder === 'function') {
                    openSheetSmsReminder($(smsBtn));
                }
                return;
            }
            var phoneBtn = e.target.closest('.checklist-phone-reminder-btn');
            if (phoneBtn) {
                e.preventDefault();
                e.stopPropagation();
                if (typeof handleSheetPhoneReminder === 'function') {
                    handleSheetPhoneReminder($(phoneBtn));
                }
                return;
            }
            var star = e.target.closest('.pin-star');
            if (!star) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            var $star = $(star);
            var clientId = $star.data('client-id');
            var matterId = $star.data('matter-id');
            var visaType = $star.data('visa-type');
            if (!clientId || !matterId) {
                return;
            }
            $star.css('pointer-events', 'none');
            $.ajax({
                url: '{{ url("/clients/sheets") }}/' + visaType + '/toggle-pin',
                method: 'POST',
                data: { client_id: clientId, matter_internal_id: matterId, _token: '{{ csrf_token() }}' },
                success: function(response) {
                    if (response.success) {
                        $star.toggleClass('pinned', !!response.is_pinned);
                        $star.attr('title', response.verified_star_title || (response.is_pinned ? 'Verified' : 'Mark as verified'));
                    }
                    $star.css('pointer-events', 'auto');
                },
                error: function() {
                    $star.css('pointer-events', 'auto');
                }
            });
        }, true);
    }

    $('.visa-sheet-page .checklist-status-select').each(function() {
        $(this).data('previous-status', $(this).val());
    });
    $(document).on('change', '.visa-sheet-page .checklist-status-select', function() {
        var $sel = $(this);
        var matterId = $sel.data('matter-id');
        var visaType = $sel.data('visa-type');
        var status = $sel.val();
        var prev = $sel.data('previous-status');
        if (!matterId || !visaType) {
            if (prev !== undefined) {
                $sel.val(prev);
            }
            return;
        }
        $sel.prop('disabled', true);
        $.ajax({
            url: '{{ url('/clients/sheets') }}/' + encodeURIComponent(String(visaType)) + '/checklist-status',
            method: 'POST',
            data: { matter_internal_id: matterId, status: status, _token: '{{ csrf_token() }}' },
            success: function(response) {
                $sel.prop('disabled', false);
                if (response.success) {
                    $sel.data('previous-status', status);
                    setTimeout(function() { window.location.reload(); }, 450);
                } else if (prev !== undefined) {
                    $sel.val(prev);
                }
            },
            error: function() {
                $sel.prop('disabled', false);
                if (prev !== undefined) {
                    $sel.val(prev);
                }
            }
        });
    });

    var visaTypeForComments = @json($visaType);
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
            $text.addClass('is-placeholder').text('—');
        } else {
            $text.removeClass('is-placeholder').text(truncateCommentText(comment, 60));
        }
        $cell.find('.sheet-comment-hint').show();
        $cell.removeClass('is-editing-comment');
    }
    function closeCommentEditor(save) {
        if (!activeCommentEditor) {
            return;
        }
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
            url: '{{ url('/clients/sheets') }}/' + encodeURIComponent(String(visaTypeForComments)) + '/comment',
            method: 'POST',
            data: {
                client_id: $cell.data('client-id'),
                matter_internal_id: $cell.data('matter-id'),
                comment: newComment,
                _token: '{{ csrf_token() }}'
            },
            success: function(response) {
                if (response.success) {
                    renderCommentDisplay($cell, response.comment || '');
                } else {
                    $textarea.prop('disabled', false).focus();
                }
            },
            error: function() {
                $textarea.prop('disabled', false).focus();
            }
        });
    }
    function openCommentEditor($cell) {
        if ($cell.hasClass('is-editing-comment')) {
            return;
        }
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
            if (e.key === 'Escape') {
                e.preventDefault();
                closeCommentEditor(false);
            } else if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                e.preventDefault();
                closeCommentEditor(true);
            }
        });
        $textarea.on('blur', function() {
            var editorState = activeCommentEditor;
            setTimeout(function() {
                if (editorState && activeCommentEditor === editorState && editorState.$cell.is($cell)) {
                    closeCommentEditor(true);
                }
            }, 150);
        });
        $textarea.on('mousedown click', function(e) {
            e.stopPropagation();
        });
    }
    if (visaTable) {
        visaTable.addEventListener('click', function(e) {
            if (e.target.closest('.sheet-comment-edit')) {
                return;
            }
            var commentCell = e.target.closest('.comment-cell-editable');
            if (!commentCell) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            openCommentEditor($(commentCell));
        }, true);
    }

    @if($tab === 'checklist')
    var sheetEmailMacroValues = null;
    var sheetEmailReminderPendingBody = null;
    var sheetSmsClientName = '';

    function showSheetModal($modal) {
        if (!$modal || !$modal.length) {
            return;
        }
        if (typeof $modal.modal === 'function') {
            $modal.modal('show');
        } else if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance($modal[0]).show();
        }
    }

    function showSheetEmailModal() {
        showSheetModal($('#emailmodal'));
    }

    function showSheetSmsModal() {
        showSheetModal($('#sheetSmsModal'));
    }

    function initSheetEmailReminderTinyMce() {
        var run = function() {
            if (typeof tinymce === 'undefined' || !$('#compose_email_message').length) {
                return;
            }
            if (tinymce.get('compose_email_message')) {
                return;
            }
            tinymce.init({
                license_key: 'gpl',
                selector: '#compose_email_message',
                height: 280,
                menubar: false,
                plugins: ['lists', 'link', 'autolink'],
                toolbar: 'bold italic underline | bullist numlist | link',
                branding: false,
                promotion: false,
                setup: function(editor) {
                    editor.on('change', function() { editor.save(); });
                }
            });
        };
        if (typeof window.ensureTinyMCELoaded === 'function') {
            window.ensureTinyMCELoaded().then(run);
            return;
        }
        run();
    }

    window.saveComposeEmail = function() {
        if (typeof tinymce !== 'undefined' && tinymce.get('compose_email_message')) {
            tinymce.get('compose_email_message').save();
        }
        if (typeof customValidate === 'function') {
            customValidate('sendmail');
        }
    };

    function buildSheetAgreementSignLink(url) {
        if (!url) {
            return '';
        }
        if (typeof window.mmBuildServiceAgreementSignLink === 'function') {
            return window.mmBuildServiceAgreementSignLink(url);
        }
        var safe = String(url)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
        return '<a href="' + safe + '" target="_blank" rel="noopener noreferrer" style="color:#2563eb;text-decoration:underline;">Sign Service Agreement</a>';
    }

    function applySheetEmailMacroReplacements(text, clientFirstName, crmRef) {
        text = text || '';
        var first = clientFirstName || '';
        if (first) {
            first = first.charAt(0).toUpperCase() + first.slice(1);
        }
        text = text.replace(/\{Client First Name\}/g, first);
        text = text.replace(/\{client reference\}/g, crmRef || '');
        if (sheetEmailMacroValues) {
            Object.keys(sheetEmailMacroValues).forEach(function(key) {
                var val = sheetEmailMacroValues[key] || '';
                if (key === 'PDF_url_for_sign') {
                    var pdfLink = buildSheetAgreementSignLink(val);
                    text = text.replace(/\{PDF_url_for_sign\}/g, pdfLink);
                    return;
                }
                text = text.replace(new RegExp('\\{' + key + '\\}', 'g'), val);
                text = text.replace(new RegExp('\\$\\{' + key + '\\}', 'g'), val);
            });
        }
        return text;
    }

    function resetSheetEmailReminderForm() {
        $('#compose_checklist_reminder_type').val('email');
        $('#compose_email_subject').val('');
        $('#sheet_reminder_template').val('');
        sheetEmailMacroValues = null;
        sheetEmailReminderPendingBody = null;
        if (typeof tinymce !== 'undefined' && tinymce.get('compose_email_message')) {
            tinymce.get('compose_email_message').setContent('');
        } else {
            $('#compose_email_message').val('');
        }
    }

    function applySheetEmailReminderPendingBody() {
        if (sheetEmailReminderPendingBody === null) {
            return;
        }
        var body = sheetEmailReminderPendingBody || '';
        sheetEmailReminderPendingBody = null;
        if (typeof tinymce !== 'undefined' && tinymce.get('compose_email_message')) {
            tinymce.get('compose_email_message').setContent(body);
        } else {
            $('#compose_email_message').val(body);
        }
    }

    function resetSheetSmsReminderForm() {
        $('#sheet_sms_checklist_reminder').val('1');
        $('#sheet_sms_message').val('').trigger('input');
        $('#sheet_sms_template').val('');
    }

    function updateSheetSmsCharCounter() {
        var len = ($('#sheet_sms_message').val() || '').length;
        var segSize = 160;
        var segs = Math.max(1, Math.ceil(len / segSize));
        var left = (segs * segSize) - len;
        $('#sheet_sms_char_count').text(len);
        $('#sheet_sms_char_max').text(segs * segSize);
        $('#sheet_sms_chars_remaining').html('&nbsp;&middot;&nbsp; ' + left + ' left in this SMS');
        $('#sheet_sms_segment_badge')
            .text(segs + ' SMS')
            .removeClass('badge-success badge-warning')
            .addClass(segs === 1 ? 'badge-success' : 'badge-warning');
    }

    function loadSheetSmsPhones(clientId, onDone) {
        var $phoneSelect = $('#sheet_sms_phone');
        $phoneSelect.empty().append('<option value="">Loading phone numbers...</option>');
        $.ajax({
            url: '{{ URL::to("/clients/fetchClientContactNo") }}',
            type: 'POST',
            dataType: 'json',
            data: { _token: '{{ csrf_token() }}', client_id: clientId },
            success: function(response) {
                var data;
                try {
                    data = (typeof response === 'string' && response.trim()) ? JSON.parse(response) : (response || {});
                } catch (e) {
                    data = {};
                }
                $phoneSelect.empty().append('<option value="">Select phone number...</option>');
                if (data.clientContacts && data.clientContacts.length > 0) {
                    data.clientContacts.forEach(function(contact) {
                        var fullPhone = (contact.country_code || '') + (contact.phone || '');
                        var label = (contact.contact_type || 'Phone') + ': ' + fullPhone;
                        $phoneSelect.append($('<option></option>').val(fullPhone).text(label));
                    });
                } else {
                    $phoneSelect.append('<option value="">No phone numbers found</option>');
                }
            },
            error: function() {
                $phoneSelect.empty().append('<option value="">Error loading phone numbers</option>');
            },
            complete: function() {
                if (typeof onDone === 'function') {
                    onDone();
                }
            }
        });
    }

    function loadSheetSmsTemplates() {
        var $templateSelect = $('#sheet_sms_template');
        $templateSelect.empty().append('<option value="">Type your own message or select a template...</option>');
        $.ajax({
            url: '{{ route("clients.sms.templates.active") }}',
            type: 'GET',
            dataType: 'json',
            success: function(response) {
                if (response.success && response.data && response.data.length > 0) {
                    response.data.forEach(function(template) {
                        $templateSelect.append($('<option></option>').val(template.id).text(template.title));
                    });
                }
            }
        });
    }

    window.openSheetEmailReminder = function($btn) {
        var clientId = $btn.data('client-id');
        var clientEmail = ($btn.data('client-email') || '').trim();
        var clientName = ($btn.data('client-name') || '').trim();
        var matterId = $btn.data('matter-id') || '';
        var crmRef = $btn.data('crm-ref') || '';
        var clientFirst = clientName.split(' ')[0] || '';

        if (!clientId) {
            if (typeof iziToast !== 'undefined') {
                iziToast.warning({ title: 'Error', message: 'Missing client data', position: 'topRight' });
            }
            return;
        }
        if (!clientEmail) {
            if (typeof iziToast !== 'undefined') {
                iziToast.warning({ title: 'Error', message: 'Client email is required to send a reminder.', position: 'topRight' });
            }
            return;
        }
        if (!matterId) {
            if (typeof iziToast !== 'undefined') {
                iziToast.warning({ title: 'Error', message: 'A client matter is required to record this reminder.', position: 'topRight' });
            }
            return;
        }
        if (!$('#emailmodal').length) {
            if (typeof iziToast !== 'undefined') {
                iziToast.error({ title: 'Error', message: 'Email popup failed to load. Please refresh the page.', position: 'topRight' });
            }
            return;
        }

        resetSheetEmailReminderForm();
        $('#sheet_reminder_client_id').val(clientId).data('first-name', clientFirst).data('crm-ref', crmRef);
        $('#sheet_reminder_email_to').val(clientId);
        $('#compose_client_matter_id').val(matterId);
        $('#compose_checklist_reminder_type').val('email');
        $('#sheet_reminder_to_display').text(clientName + ' <' + clientEmail + '>');
        $('#sheetEmailReminderLabel').text('Email Reminder — ' + (clientName || 'Client'));

        var $templateSelect = $('#sheet_reminder_template');
        if (!$templateSelect.data('default-html')) {
            $templateSelect.data('default-html', $templateSelect.html());
        } else {
            $templateSelect.html($templateSelect.data('default-html'));
        }
        $templateSelect.val('');

        $.get('{{ route('clients.getComposeDefaults') }}', { client_matter_id: matterId })
            .done(function(res) {
                sheetEmailMacroValues = res.macro_values || null;
                if (res.matter_templates && res.matter_templates.length) {
                    $templateSelect.empty().append('<option value="">Select</option>');
                    res.matter_templates.forEach(function(t) {
                        $templateSelect.append($('<option></option>').attr('value', t.id).text(t.name || 'Template'));
                    });
                }

                var lastChecklist = res.last_checklist_email || null;
                if (lastChecklist && (lastChecklist.message || lastChecklist.subject)) {
                    if (lastChecklist.template_id) {
                        $templateSelect.val(String(lastChecklist.template_id));
                    }
                    $('#compose_email_subject').val(lastChecklist.subject || '');
                    sheetEmailReminderPendingBody = lastChecklist.message || '';
                    $('#compose_email_message').val(sheetEmailReminderPendingBody);
                } else {
                    var firstTemplate = res.template
                        || (res.matter_templates && res.matter_templates.length ? res.matter_templates[0] : null);
                    if (firstTemplate) {
                        if (firstTemplate.id) {
                            $templateSelect.val(String(firstTemplate.id));
                        }
                        $('#compose_email_subject').val(
                            applySheetEmailMacroReplacements(firstTemplate.subject || '', clientFirst, crmRef)
                        );
                        sheetEmailReminderPendingBody = applySheetEmailMacroReplacements(
                            firstTemplate.description || '',
                            clientFirst,
                            crmRef
                        );
                        $('#compose_email_message').val(sheetEmailReminderPendingBody);
                    }
                }
            })
            .always(function() {
                initSheetEmailReminderTinyMce();
                showSheetEmailModal();
            });
    };

    window.openSheetSmsReminder = function($btn) {
        var clientId = $btn.data('client-id');
        var clientName = ($btn.data('client-name') || '').trim();
        var matterId = $btn.data('matter-id') || '';

        if (!clientId) {
            if (typeof iziToast !== 'undefined') {
                iziToast.warning({ title: 'Error', message: 'Missing client data', position: 'topRight' });
            }
            return;
        }
        if (!matterId) {
            if (typeof iziToast !== 'undefined') {
                iziToast.warning({ title: 'Error', message: 'A client matter is required to record this reminder.', position: 'topRight' });
            }
            return;
        }
        if (!$('#sheetSmsModal').length) {
            if (typeof iziToast !== 'undefined') {
                iziToast.error({ title: 'Error', message: 'SMS popup failed to load. Please refresh the page.', position: 'topRight' });
            }
            return;
        }

        sheetSmsClientName = clientName;
        resetSheetSmsReminderForm();
        $('#sheet_sms_client_id').val(clientId);
        $('#sheet_sms_matter_id').val(matterId);
        $('#sheetSmsReminderLabel').html((typeof crmIconLegacy === 'function' ? crmIconLegacy('fas fa-sms') : '<i class="fas fa-sms"></i>') + ' SMS Reminder — ' + (clientName || 'Client'));
        loadSheetSmsTemplates();
        loadSheetSmsPhones(clientId, function() {
            var hasPhone = false;
            $('#sheet_sms_phone option').each(function() {
                if ($(this).val()) {
                    hasPhone = true;
                }
            });
            if (!hasPhone) {
                if (typeof iziToast !== 'undefined') {
                    iziToast.warning({ title: 'Error', message: 'Client phone number is required to send a reminder.', position: 'topRight' });
                }
                return;
            }
            showSheetSmsModal();
        });
    };

    window.handleSheetPhoneReminder = function($btn) {
        var matterId = $btn.data('matter-id');
        var visaType = $btn.data('visa-type');

        if (!matterId || !visaType) {
            if (typeof iziToast !== 'undefined') {
                iziToast.warning({ title: 'Error', message: 'Cannot record phone reminder: missing matter data', position: 'topRight' });
            }
            return;
        }
        if (!confirm('Record a phone reminder for this client?')) {
            return;
        }

        $btn.prop('disabled', true);
        $.ajax({
            url: '{{ url('/clients/sheets') }}/' + encodeURIComponent(String(visaType)) + '/record-reminder',
            method: 'POST',
            data: {
                matter_internal_id: matterId,
                type: 'phone',
                _token: '{{ csrf_token() }}'
            },
            success: function(response) {
                $btn.prop('disabled', false);
                if (response.success) {
                    if (typeof iziToast !== 'undefined') {
                        iziToast.success({ title: 'Recorded', message: response.message || 'Phone reminder recorded', position: 'topRight', timeout: 2000 });
                    }
                    setTimeout(function() { window.location.reload(); }, 500);
                } else if (typeof iziToast !== 'undefined') {
                    iziToast.error({ title: 'Error', message: response.message || 'Could not record phone reminder', position: 'topRight' });
                }
            },
            error: function(xhr) {
                $btn.prop('disabled', false);
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not record phone reminder.';
                if (typeof iziToast !== 'undefined') {
                    iziToast.error({ title: 'Error', message: msg, position: 'topRight' });
                }
            }
        });
    };

    $('#emailmodal').on('hidden.bs.modal', function() {
        resetSheetEmailReminderForm();
    });

    $('#sheet_reminder_template').on('change', function() {
        var templateId = $(this).val();
        if (!templateId) {
            return;
        }
        var clientFirst = $('#sheet_reminder_client_id').data('first-name') || '';
        var crmRef = $('#sheet_reminder_client_id').data('crm-ref') || '';
        $.get('{{ route('clients.gettemplates') }}', { id: templateId }, function(response) {
            var res = typeof response === 'string' ? JSON.parse(response) : response;
            if (!res) {
                return;
            }
            var subject = applySheetEmailMacroReplacements(res.subject || '', clientFirst, crmRef);
            var body = applySheetEmailMacroReplacements(res.description || '', clientFirst, crmRef);
            $('#compose_email_subject').val(subject);
            if (typeof tinymce !== 'undefined' && tinymce.get('compose_email_message')) {
                tinymce.get('compose_email_message').setContent(body);
            } else {
                $('#compose_email_message').val(body);
            }
        });
    });

    $('#emailmodal').on('shown.bs.modal', function() {
        initSheetEmailReminderTinyMce();
        applySheetEmailReminderPendingBody();
    });

    $('#sheetSmsModal').on('hidden.bs.modal', function() {
        resetSheetSmsReminderForm();
    });

    $('#sheet_sms_message').on('input', updateSheetSmsCharCounter);

    $('#sheet_sms_template').on('change', function() {
        var id = $(this).val();
        if (!id) {
            return;
        }
        $.ajax({
            url: '/clients/sms-template/' + id + '/compose',
            type: 'GET',
            dataType: 'json',
            success: function(response) {
                if (!response.success || !response.data) {
                    if (typeof iziToast !== 'undefined') {
                        iziToast.error({ title: 'Error', message: response.message || 'Could not load SMS template', position: 'topRight' });
                    }
                    return;
                }
                var name = sheetSmsClientName || '';
                var processedMessage = response.data.message || '';
                processedMessage = processedMessage.replace(/\{first_name\}/g, name.split(' ')[0] || '');
                processedMessage = processedMessage.replace(/\{last_name\}/g, name.split(' ').slice(1).join(' ') || '');
                processedMessage = processedMessage.replace(/\{client_name\}/g, name);
                processedMessage = processedMessage.replace(/\{full_name\}/g, name);
                if (processedMessage.length > 320) {
                    processedMessage = processedMessage.slice(0, 320);
                }
                $('#sheet_sms_message').val(processedMessage).trigger('input');
            }
        });
    });

    $('#sheetSmsForm').on('submit', function(e) {
        e.preventDefault();
        var $submitBtn = $('#sheetSendSmsBtn');
        var originalText = $submitBtn.html();
        $submitBtn.prop('disabled', true).html((typeof crmIconLegacy === 'function' ? crmIconLegacy('fas fa-spinner fa-spin') : '<i class="fas fa-spinner fa-spin"></i>') + ' Sending...');

        $.ajax({
            url: '{{ route("clients.sms.send") }}',
            type: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                client_id: $('#sheet_sms_client_id').val(),
                client_matter_id: $('#sheet_sms_matter_id').val(),
                checklist_reminder: 1,
                phone: $('#sheet_sms_phone').val(),
                message: $('#sheet_sms_message').val()
            },
            success: function(response) {
                if (response.success) {
                    if (typeof iziToast !== 'undefined') {
                        iziToast.success({ title: 'Success', message: 'SMS sent successfully!', position: 'topRight' });
                    }
                    $('#sheetSmsModal').modal('hide');
                    setTimeout(function() { window.location.reload(); }, 800);
                } else if (typeof iziToast !== 'undefined') {
                    iziToast.error({ title: 'Error', message: response.message || 'Failed to send SMS', position: 'topRight' });
                }
            },
            error: function(xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'An error occurred while sending SMS';
                if (typeof iziToast !== 'undefined') {
                    iziToast.error({ title: 'Error', message: msg, position: 'topRight' });
                }
            },
            complete: function() {
                $submitBtn.prop('disabled', false).html(originalText);
            }
        });
    });
    @endif
});
</script>
@endpush
