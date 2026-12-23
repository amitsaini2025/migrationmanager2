@php
    $branchOffices = $branchOffices ?? \App\Support\BranchOffice::dropdownOffices();
    $selectedOfficeId = old('office_id', $selectedOfficeId ?? \App\Support\BranchOffice::defaultOfficeIdForStaff(Auth::user()));
    $required = $required ?? true;
@endphp
<div class="form-group {{ $wrapperClass ?? '' }}">
    <label for="{{ $selectId ?? 'lead_office_id' }}">Branch @if($required)<span class="text-danger">*</span>@endif</label>
    <select id="{{ $selectId ?? 'lead_office_id' }}" name="office_id" class="form-control" @if($required) required @endif>
        <option value="">Select branch</option>
        @foreach($branchOffices as $office)
            <option value="{{ $office->id }}" {{ (string) $selectedOfficeId === (string) $office->id ? 'selected' : '' }}>
                {{ $office->office_name }}
            </option>
        @endforeach
    </select>
    @error('office_id')
        <span class="text-danger">{{ $message }}</span>
    @enderror
</div>
