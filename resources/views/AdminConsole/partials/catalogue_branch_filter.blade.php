@if (! empty($catalogueOffices) && $catalogueOffices->isNotEmpty())
    <form method="GET" action="{{ url()->current() }}" class="form-inline mb-3">
        @foreach (request()->except(['office_id', 'page']) as $key => $value)
            @if (is_scalar($value))
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endif
        @endforeach
        <div class="form-group mb-0">
            <label for="catalogue_office_id" class="mr-2 mb-0">Branch</label>
            <select name="office_id" id="catalogue_office_id" class="form-control" onchange="this.form.submit()">
                @foreach ($catalogueOffices as $office)
                    <option value="{{ $office->id }}" @selected((int) $catalogueOfficeId === (int) $office->id)>
                        {{ $office->office_name }}
                    </option>
                @endforeach
            </select>
        </div>
    </form>
@endif
