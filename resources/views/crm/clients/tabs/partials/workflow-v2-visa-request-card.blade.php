@php
    $visaRequestOpen = ($visaRequest['status'] ?? '') === 'Open';
    $visaRequestCanEdit = $visaRequestOpen && !empty($visaRequestCanEdit);
    $visaRequestChecks = $visaRequest['checks'] ?? [];
    $visaRequestTypes = $visaRequestTypes ?? [];
    $visaRequestCheckLabels = $visaRequestCheckLabels ?? [];
    $visaRequestExtensions = $visaRequestExtensions ?? ['None', 'Requested', 'Approved', 'Declined'];
@endphp
@if($visaRequestOpen)
    <div class="workflow-v2-visa-rfi" data-request-id="{{ $visaRequest['id'] ?? '' }}">
        <div class="workflow-v2-visa-rfi-head">
            <h3>Request: {{ $visaRequest['from'] ?? '' }}</h3>
            @if(!empty($visaRequest['due_label']))
                <span class="workflow-v2-alert-pill is-{{ $visaRequest['due_class'] === 'r' ? 'urgent' : ($visaRequest['due_class'] === 'a' ? 'soon' : 'check') }}">{{ $visaRequest['due_label'] }}</span>
            @endif
        </div>
        <div class="workflow-v2-eoi-field-grid">
            <label class="workflow-v2-eoi-field">
                <span>Request type</span>
                <select class="js-visa-workflow-request-field" data-request-id="{{ $visaRequest['id'] }}" data-request-key="type" {{ $visaRequestCanEdit ? '' : 'disabled' }}>
                    @foreach($visaRequestTypes as $requestType)
                        <option value="{{ $requestType }}" @selected(($visaRequest['type'] ?? '') === $requestType)>{{ $requestType }}</option>
                    @endforeach
                </select>
            </label>
            <label class="workflow-v2-eoi-field">
                <span>Request reference</span>
                <input class="js-visa-workflow-request-field" type="text" value="{{ $visaRequest['ref'] ?? '' }}" data-request-id="{{ $visaRequest['id'] }}" data-request-key="ref" {{ $visaRequestCanEdit ? '' : 'disabled' }}>
            </label>
            <label class="workflow-v2-eoi-field">
                <span>Date received *</span>
                <input class="js-visa-workflow-request-field" type="date" value="{{ $visaRequest['received'] ?? '' }}" data-request-id="{{ $visaRequest['id'] }}" data-request-key="received" {{ $visaRequestCanEdit ? '' : 'disabled' }}>
            </label>
            <label class="workflow-v2-eoi-field">
                <span>Due date from letter *</span>
                <input class="js-visa-workflow-request-field" type="date" value="{{ $visaRequest['due'] ?? '' }}" data-request-id="{{ $visaRequest['id'] }}" data-request-key="due" {{ $visaRequestCanEdit ? '' : 'disabled' }}>
            </label>
            <label class="workflow-v2-eoi-field">
                <span>Extension</span>
                <select class="js-visa-workflow-request-field" data-request-id="{{ $visaRequest['id'] }}" data-request-key="extension" {{ $visaRequestCanEdit ? '' : 'disabled' }}>
                    @foreach($visaRequestExtensions as $extension)
                        <option value="{{ $extension }}" @selected(($visaRequest['extension'] ?? 'None') === $extension)>{{ $extension }}</option>
                    @endforeach
                </select>
            </label>
            @if(($visaRequest['extension'] ?? '') === 'Approved')
                <label class="workflow-v2-eoi-field">
                    <span>New due date *</span>
                    <input class="js-visa-workflow-request-field" type="date" value="{{ $visaRequest['new_due'] ?? '' }}" data-request-id="{{ $visaRequest['id'] }}" data-request-key="new_due" {{ $visaRequestCanEdit ? '' : 'disabled' }}>
                </label>
            @endif
            <label class="workflow-v2-eoi-field">
                <span>Response date *</span>
                <input class="js-visa-workflow-request-field" type="date" value="{{ $visaRequest['responded'] ?? '' }}" data-request-id="{{ $visaRequest['id'] }}" data-request-key="responded" {{ $visaRequestCanEdit ? '' : 'disabled' }}>
            </label>
        </div>
        @if(($visaRequest['extension'] ?? '') === 'Requested')
            <p class="workflow-v2-eoi-warn">The original due date still applies until the extension is approved.</p>
        @endif
        @foreach($visaRequestCheckLabels as $checkKey => $checkLabel)
            <label class="workflow-v2-visa-rfi-check">
                <input type="checkbox" class="js-visa-workflow-request-check" data-request-id="{{ $visaRequest['id'] }}" data-request-check="{{ $checkKey }}" {{ !empty($visaRequestChecks[$checkKey]) ? 'checked' : '' }} {{ $visaRequestCanEdit ? '' : 'disabled' }}>
                <span>{{ $checkLabel }}</span>
            </label>
        @endforeach
        @if($visaRequestCanEdit)
            <div class="workflow-v2-visa-rfi-actions">
                <button type="button" class="js-visa-workflow-request-dismiss" data-request-id="{{ $visaRequest['id'] }}">No longer needed</button>
                <button type="button" class="js-visa-workflow-request-complete" data-request-id="{{ $visaRequest['id'] }}" {{ empty($visaRequest['can_complete']) ? 'disabled' : '' }}>Complete request &amp; return to stage</button>
            </div>
        @endif
    </div>
@else
    <div class="workflow-v2-visa-rfi-closed">
        <span>
            <b>{{ $visaRequest['type'] ?? '' }}</b> {{ $visaRequest['ref'] ?? '' }}<br>
            <span class="workflow-v2-eoi-empty">{{ $visaRequest['from'] ?? '' }}{{ !empty($visaRequest['received_display']) ? ', received '.$visaRequest['received_display'] : '' }}{{ !empty($visaRequest['responded_display']) ? ', answered '.$visaRequest['responded_display'] : '' }}</span>
        </span>
        <span class="workflow-v2-alert-pill">{{ $visaRequest['status'] ?? '' }}</span>
    </div>
@endif
