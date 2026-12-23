@php
    $principalCandidates = $principalCandidates ?? collect();
    $selectedPrincipalId = old('principal_staff_id', $selectedPrincipalId ?? null);
@endphp
<div class="form-group">
    <label for="principal_staff_id">Principal MARA agent</label>
    <select class="form-control mm-select" name="principal_staff_id" id="principal_staff_id">
        <option value="">Select Principal MARA agent</option>
        @foreach($principalCandidates as $agent)
            <option value="{{ $agent->id }}" {{ (string) $selectedPrincipalId === (string) $agent->id ? 'selected' : '' }}>
                {{ trim($agent->first_name.' '.$agent->last_name) }}
            </option>
        @endforeach
    </select>
    @if($principalCandidates->isEmpty())
        <small class="form-text text-muted">Active MARA agents in this branch will appear here after they are assigned to the branch.</small>
    @endif
    @if(!empty($principalNeedsReplacement))
        <small class="form-text text-warning">The current principal is no longer an active MARA agent in this branch. Choose a replacement when you are ready. Saving other branch details will keep the current principal.</small>
    @endif
    @if ($errors->has('principal_staff_id'))
        <span class="custom-error" role="alert">
            <strong>{{ $errors->first('principal_staff_id') }}</strong>
        </span>
    @endif
</div>
