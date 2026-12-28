@php
    $eoiDashboardChecked = filter_var(old('eoi_dashboard_enabled', $eoiDashboardEnabled ?? false), FILTER_VALIDATE_BOOLEAN);
@endphp
<div class="form-group">
    <input type="hidden" name="eoi_dashboard_enabled" value="0">
    <label class="d-flex align-items-center mb-0">
        <input type="checkbox" name="eoi_dashboard_enabled" id="eoi_dashboard_enabled" value="1" class="mr-2"
            @checked($eoiDashboardChecked)>
        <span>CAN Access EOI Dashboard page</span>
    </label>
    <small class="text-muted d-block mt-1">Unchecked by default. Super Admin is checked by default and can always open EOI Dashboard. Other staff can open it only when this is on.</small>
</div>
<script>
(function () {
    var roleSelect = document.getElementById('role');
    var dashboardBox = document.getElementById('eoi_dashboard_enabled');
    if (!roleSelect || !dashboardBox) {
        return;
    }
    roleSelect.addEventListener('change', function () {
        if (String(roleSelect.value) === '1') {
            dashboardBox.checked = true;
        }
    });
})();
</script>
