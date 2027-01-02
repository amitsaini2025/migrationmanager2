@if (! empty($catalogueOfficeId))
    <input type="hidden" name="office_id" value="{{ $catalogueOfficeId }}">
@endif
@if (! empty($catalogueOfficeName))
    <p class="text-muted small mb-3">Branch: {{ $catalogueOfficeName }}</p>
@endif
