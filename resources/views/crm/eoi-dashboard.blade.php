@extends('layouts.crm_client_detail')
@section('title', 'EOI / ROI Dashboard')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/listing-pagination.css') }}">
<style>
.gsm{background:linear-gradient(135deg,#f5f7fa 0%,#c3cfe2 100%);border-radius:10px;padding:28px 32px 40px;min-height:78vh;font-size:14.5px;line-height:1.5;color:#343a40;min-width:0}
.gsm *,.gsm-dialog *{box-sizing:border-box}.gsm h1,.gsm h2,.gsm h3,.gsm p{margin:0}
.gsm-head{display:flex;flex-wrap:wrap;gap:12px;align-items:center;border-bottom:2px solid #d5d9e0;padding-bottom:16px;margin-bottom:22px}.gsm h1{font-size:25px;font-weight:700;display:flex;gap:10px;align-items:center}
.gsm h2{font-size:18px;font-weight:700;margin-bottom:14px;display:flex;gap:8px;align-items:center}
.gsm-card{background:#fff;border:1px solid #e3e6eb;border-radius:8px;box-shadow:0 2px 8px #0000000f;padding:20px;margin-bottom:20px;min-width:0}
.gsm-row{display:flex;flex-wrap:wrap;gap:10px;align-items:center}.gsm-right{margin-left:auto}.gsm-mut{color:#626b74}.gsm-sm{font-size:13px}
.gsm .btn{font:600 14px "Segoe UI",system-ui,sans-serif;border:1px solid #ced4da;border-radius:6px;background:#fff;color:#495057;padding:8px 15px;min-height:38px;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:6px}
.gsm .b-main{background:linear-gradient(135deg,#667eea,#764ba2);border-color:transparent;color:#fff}
.gsm a.lnk{color:#2f62d9;font-weight:600;text-decoration:none}.gsm a.lnk:hover{text-decoration:underline}
.gsm-scroll{overflow-x:auto}.gsm table{width:100%;border-collapse:collapse}.gsm th{background:linear-gradient(135deg,#f8f9fa,#e9ecef);text-align:left;font-size:12.5px;font-weight:700;text-transform:uppercase;letter-spacing:.03em;padding:13px 11px;border-bottom:2px solid #dee2e6;white-space:nowrap}.gsm td{padding:12px 11px;border-bottom:1px solid #edf0f3;vertical-align:top}
.gsm-pill{display:inline-block;border-radius:99px;padding:3px 11px;font-size:12.5px;font-weight:700;background:#e9ecef;color:#495057;white-space:nowrap}.gsm-pill.a{background:#fdf0cd;color:#7d5700}.gsm-pill.r{background:#f9dcd7;color:#a32f1e}.gsm-pill.b{background:#dfe8fd;color:#2750b8}
.gsm-figs{display:grid;grid-template-columns:repeat(auto-fit,minmax(165px,1fr));gap:14px;margin-bottom:20px}.gsm-figs a,.gsm-figs .gsm-fig{background:#fff;border:1px solid #e3e6eb;border-radius:8px;box-shadow:0 2px 8px #0000000f;padding:16px 18px;text-decoration:none;color:#5b646d;font-weight:500;display:block}.gsm-figs a:first-child,.gsm-figs .gsm-fig:first-child{background:linear-gradient(135deg,#4680f5,#2f57ab);color:#fff}.gsm-figs b{display:block;font-size:32px;line-height:1.15;color:#343a40}.gsm-figs a:first-child b,.gsm-figs .gsm-fig:first-child b{color:#fff}.gsm-figs .hot b{color:#b53a28}
.gsm-two{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);gap:20px;align-items:start}.gsm-bar{display:grid;grid-template-columns:minmax(0,200px) 1fr 26px;gap:10px;align-items:center;padding:6px 0;color:inherit;text-decoration:none}.gsm-bar:hover{color:#2f62d9}.gsm-bar i{display:block;height:15px;border-radius:3px;background:linear-gradient(90deg,#667eea,#764ba2)}.gsm-bar b{text-align:right}
.gsm-pager{margin-top:16px}
.gsm-pager .pagination{display:flex;list-style:none;padding:0;margin:0;justify-content:center;flex-wrap:wrap;gap:3px}
.gsm-pager .pagination li{margin:0;list-style:none}
.gsm-pager .pagination li a,.gsm-pager .pagination li span{display:flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 6px;font-size:14px;color:#666;background:#fff;border:1px solid #dee2e6;border-radius:4px;text-decoration:none;white-space:nowrap;box-sizing:border-box}
.gsm-pager .pagination li.active span{background-color:#007bff;border-color:#007bff;color:#fff;font-weight:500}
.gsm-pager .pagination li.disabled span{color:#ccc;background-color:#fff;border-color:#dee2e6;cursor:not-allowed;opacity:.6}
.gsm-pager .pagination li a:hover{background-color:#e9ecef;border-color:#dee2e6;color:#0056b3;text-decoration:none;box-shadow:0 2px 4px rgba(0,0,0,.1)}
.gsm-pager .pagination li:first-child,.gsm-pager .pagination li:last-child{margin:0 5px}
.gsm-pager .pagination li:first-child a,.gsm-pager .pagination li:last-child a,.gsm-pager .pagination li:first-child span,.gsm-pager .pagination li:last-child span{padding:0 8px;font-weight:500}
@media(max-width:1000px){.gsm-two{grid-template-columns:minmax(0,1fr)}}
@media(max-width:760px){.gsm{padding:18px 14px}.gsm-card{padding:15px}}
</style>
@endsection

@section('content')
@php
    $clientUrl = function (array $row): string {
        $params = ['client_id' => base64_encode(convert_uuencode((string) $row['client_id']))];
        if (! empty($row['matter_id'])) {
            $params['client_unique_matter_ref_no'] = $row['matter_id'];
            $params['tab'] = $row['tab'] ?? 'eoiroi';
        }

        return route('clients.detail', $params);
    };
    $sheetUrl = function (array $query) use ($canOpenSheet): ?string {
        if (! $canOpenSheet) {
            return null;
        }

        return route('clients.sheets.eoi-roi', $query);
    };
    $stageMax = max(1, collect($stages)->max('count') ?: 1);
    $officerMax = max(1, collect($officers)->max('count') ?: 1);
    $priorityClass = function (string $priority): string {
        return match ($priority) {
            'Urgent' => 'r',
            'Soon' => 'a',
            default => 'b',
        };
    };
@endphp
<div class="listing-container">
    <section class="listing-section" style="padding-top: 16px;">
        <div class="listing-section-body">
            <main class="gsm">
                <div class="gsm-head">
                    <h1>
                        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 14l4-4M3.3 19a10 10 0 1 1 17.4 0"/></svg>
                        EOI / ROI Dashboard
                    </h1>
                    @if($canOpenSheet)
                        <a class="btn b-main gsm-right" href="{{ route('clients.sheets.eoi-roi') }}">Open EOI/ROI Sheet</a>
                    @endif
                </div>

                <div class="gsm-figs">
                    @foreach($figures as $figure)
                        @php $href = $sheetUrl($figure['sheet'] ?? ['chip' => $figure['key']]); @endphp
                        @if($href)
                            <a href="{{ $href }}" class="{{ ! empty($figure['hot']) && $figure['count'] ? 'hot' : '' }}">
                                <b>{{ $figure['count'] }}</b>{{ $figure['label'] }}
                            </a>
                        @else
                            <div class="gsm-fig {{ ! empty($figure['hot']) && $figure['count'] ? 'hot' : '' }}">
                                <b>{{ $figure['count'] }}</b>{{ $figure['label'] }}
                            </div>
                        @endif
                    @endforeach
                </div>

                <div class="gsm-two">
                    <section class="gsm-card">
                        <h2>Action list</h2>
                        <div class="gsm-scroll">
                            <table>
                                <thead>
                                    <tr><th>Client</th><th>What is due</th><th>Person responsible</th><th>Priority</th></tr>
                                </thead>
                                <tbody>
                                    @forelse($actions as $action)
                                        <tr>
                                            <td>
                                                <a class="lnk" href="{{ $clientUrl($action) }}">{{ $action['client_name'] }}</a>
                                                @if($action['crm_client_ref'] !== '')
                                                    <div class="gsm-sm gsm-mut">{{ $action['crm_client_ref'] }}</div>
                                                @endif
                                            </td>
                                            <td>
                                                {{ $action['what'] }}
                                                @if(! empty($action['more']))
                                                    <span class="gsm-sm gsm-mut">+{{ $action['more'] }} more</span>
                                                @endif
                                            </td>
                                            <td>{{ $action['person_responsible'] }}</td>
                                            <td><span class="gsm-pill {{ $priorityClass($action['priority']) }}">{{ $action['priority'] }}</span></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4">Nothing is due.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if($actions->hasPages())
                            <div class="gsm-pager card-footer">
                                {{ $actions->appends(request()->except($actions->getPageName()))->links() }}
                            </div>
                        @endif
                    </section>
                    <section class="gsm-card">
                        <h2>Files by workflow stage</h2>
                        @foreach($stages as $stage)
                            @php
                                $barHref = ($canOpenSheet && ctype_digit((string) $stage['key']))
                                    ? route('clients.sheets.eoi-roi', ['chip' => 'active', 'stage' => $stage['key']])
                                    : null;
                            @endphp
                            @if($barHref)
                                <a class="gsm-bar" href="{{ $barHref }}">
                                    <span>{{ $stage['label'] }}</span>
                                    <span>@if($stage['count'])<i style="width:{{ ($stage['count'] / $stageMax) * 100 }}%"></i>@endif</span>
                                    <b>{{ $stage['count'] }}</b>
                                </a>
                            @else
                                <div class="gsm-bar">
                                    <span>{{ $stage['label'] }}</span>
                                    <span>@if($stage['count'])<i style="width:{{ ($stage['count'] / $stageMax) * 100 }}%"></i>@endif</span>
                                    <b>{{ $stage['count'] }}</b>
                                </div>
                            @endif
                        @endforeach
                    </section>
                </div>

                <div class="gsm-two">
                    <section class="gsm-card">
                        <h2>Dates coming up</h2>
                        <div class="gsm-scroll">
                            <table>
                                <thead>
                                    <tr><th>Date</th><th>Client</th><th>What happens</th></tr>
                                </thead>
                                <tbody>
                                    @forelse($dates as $dateRow)
                                        <tr>
                                            <td>{{ $dateRow['date_display'] }}</td>
                                            <td><a class="lnk" href="{{ $clientUrl($dateRow) }}">{{ $dateRow['client_name'] }}</a></td>
                                            <td>{{ $dateRow['what'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="3">No dates in the warning window.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if($dates->hasPages())
                            <div class="gsm-pager card-footer">
                                {{ $dates->appends(request()->except($dates->getPageName()))->links() }}
                            </div>
                        @endif
                    </section>
                    <section class="gsm-card">
                        <h2>Workload by person responsible</h2>
                        @forelse($officers as $officer)
                            @php
                                $officerHref = $canOpenSheet
                                    ? route('clients.sheets.eoi-roi', ['chip' => 'active', 'person_responsible' => $officer['id']])
                                    : null;
                            @endphp
                            @if($officerHref)
                                <a class="gsm-bar" href="{{ $officerHref }}">
                                    <span>{{ $officer['name'] }}</span>
                                    <span>@if($officer['count'])<i style="width:{{ ($officer['count'] / $officerMax) * 100 }}%"></i>@endif</span>
                                    <b>{{ $officer['count'] }}</b>
                                </a>
                            @else
                                <div class="gsm-bar">
                                    <span>{{ $officer['name'] }}</span>
                                    <span>@if($officer['count'])<i style="width:{{ ($officer['count'] / $officerMax) * 100 }}%"></i>@endif</span>
                                    <b>{{ $officer['count'] }}</b>
                                </div>
                            @endif
                        @empty
                            <p class="gsm-mut">No Person Responsible staff found.</p>
                        @endforelse
                    </section>
                </div>
            </main>
        </div>
    </section>
</div>
@endsection
