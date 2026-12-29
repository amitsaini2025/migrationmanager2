{{-- Heavy Workflow tab body (matter + stages + checklist). Included eagerly or via lazy endpoint. --}}
<?php
$workflowSelectedMatter = null;

if (isset($id1) && $id1 != "") {
    $workflowSelectedMatter = DB::table('client_matters as cm')
        ->leftJoin('matters as m', 'cm.sel_matter_id', '=', 'm.id')
        ->where('cm.client_id', $fetchedData->id)
        ->where('cm.client_unique_matter_no', $id1)
        ->select(array_values(array_filter([
            'cm.id', 'cm.client_unique_matter_no', 'm.title', 'cm.sel_matter_id', 'cm.workflow_stage_id', 'cm.workflow_id', 'cm.matter_status', 'cm.deadline', 'cm.sel_migration_agent',
            Schema::hasColumn('client_matters', 'eoi_workflow_data') ? 'cm.eoi_workflow_data' : null,
        ])))
        ->first();
} else {
    $workflowSelectedMatter = DB::table('client_matters as cm')
        ->leftJoin('matters as m', 'cm.sel_matter_id', '=', 'm.id')
        ->where('cm.client_id', $fetchedData->id)
        ->select(array_values(array_filter([
            'cm.id', 'cm.client_unique_matter_no', 'm.title', 'cm.sel_matter_id', 'cm.workflow_stage_id', 'cm.workflow_id', 'cm.matter_status', 'cm.deadline', 'cm.sel_migration_agent',
            Schema::hasColumn('client_matters', 'eoi_workflow_data') ? 'cm.eoi_workflow_data' : null,
        ])))
        ->orderBy('cm.id', 'desc')
        ->first();
}

$workflowId = $workflowSelectedMatter ? ($workflowSelectedMatter->workflow_id ?? null) : null;
$workflowName = $workflowId
    ? DB::table('workflows')->where('id', $workflowId)->value('name')
    : null;
$wfShowEoiLayout = \App\Support\EoiRoiWorkflowStages::isEoiRoiWorkflowName($workflowName);
$eoiWorkflowAlerts = [];
if ($wfShowEoiLayout && isset($fetchedData) && $fetchedData instanceof \App\Models\Admin) {
    $eoiWorkflowAlerts = app(\App\Services\EoiRoiTabAlertService::class)->forClient($fetchedData);
}
$workflowAllStages = $workflowId
    ? DB::table('workflow_stages')->where('workflow_id', $workflowId)->orderByRaw('COALESCE(sort_order, id) ASC')->get()
    : DB::table('workflow_stages')->orderByRaw('COALESCE(sort_order, id) ASC')->get();

if ($workflowSelectedMatter) {
    \App\Support\WorkflowStageChecklistSync::ensureSeededForMatter($workflowSelectedMatter->id);
}

$wf = \App\Support\WorkflowV2Display::build($workflowSelectedMatter, $fetchedData, $workflowAllStages);
extract($wf);
$eoiWorkflowPanel = ($wfShowEoiLayout && $workflowSelectedMatter && isset($fetchedData))
    ? \App\Support\EoiRoiWorkflowPanel::forMatter($workflowSelectedMatter, $fetchedData, $workflowAllStages)
    : [];
?>

@include('crm.clients.tabs.partials.workflow-v2-content', [
    'wfShowEoiLayout' => $wfShowEoiLayout,
    'eoiWorkflowAlerts' => $eoiWorkflowAlerts,
    'eoiWorkflowPanel' => $eoiWorkflowPanel,
    'wfShowHeader' => true,
    'wfShowToolbar' => true,
    // Footer "Advance to next stage" matches prototype; keep header arrow too.
    'wfShowHeaderAdvance' => true,
    'wfShowFooterAdvance' => true,
    'wfChecklistInteractive' => true,
    'wfAdvanceButtonId' => 'workflow-tab-proceed-to-next-stage',
    'wfBackButtonId' => 'workflow-tab-back-to-previous-stage',
    'wfReopenButtonId' => 'workflow-tab-reopen',
    'wfChangeWorkflowButtonId' => 'workflow-tab-change-workflow',
    'wfDiscontinueButtonId' => 'workflow-tab-discontinue',
])
