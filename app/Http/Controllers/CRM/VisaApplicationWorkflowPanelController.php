<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\ClientMatter;
use App\Models\VisaWorkflowRequest;
use App\Models\VisaWorkflowTask;
use App\Models\WorkflowStage;
use App\Support\StaffClientVisibility;
use App\Support\VisaApplicationWorkflowPanel;
use App\Support\WorkflowStageNavigation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class VisaApplicationWorkflowPanelController extends Controller
{
    public function saveFields(Request $request): JsonResponse
    {
        $matter = $this->visaMatterOrFail($request);
        if ($matter instanceof JsonResponse) {
            return $matter;
        }

        $client = Admin::query()->find((int) $matter->client_id);
        if (! $client) {
            return response()->json(['status' => false, 'message' => 'Client not found.'], 404);
        }

        foreach ([
            'followUp',
            'nomDue',
            'nomDate',
            'nomOut',
            'invite',
            'lodgeBy',
            'visaDate',
            'nextCheck',
            'resultDate',
            'reviewDue',
            'person_responsible',
        ] as $emptyable) {
            if ($request->exists($emptyable) && $request->input($emptyable) === '') {
                $request->merge([$emptyable => null]);
            }
        }

        $validated = $request->validate([
            'sub' => 'nullable|string|max:20',
            'nom' => 'nullable|string|max:20',
            'state' => 'nullable|string|max:10',
            'followUp' => 'nullable|date',
            'nomDue' => 'nullable|date',
            'nomBy' => 'nullable|string|max:255',
            'nomRef' => 'nullable|string|max:255',
            'nomDate' => 'nullable|date',
            'nomResult' => 'nullable|string|max:20',
            'nomOut' => 'nullable|date',
            'invite' => 'nullable|date',
            'lodgeBy' => 'nullable|date',
            'after' => 'nullable|string|max:50',
            'visaBy' => 'nullable|string|max:255',
            'trn' => 'nullable|string|max:255',
            'visaDate' => 'nullable|date',
            'nextCheck' => 'nullable|date',
            'result' => 'nullable|string|max:20',
            'resultDate' => 'nullable|date',
            'reviewDue' => 'nullable|date',
            'person_responsible' => 'nullable|integer',
            'nextAction' => 'nullable|string|max:500',
        ]);

        VisaApplicationWorkflowPanel::saveFields($matter, $client, $validated);
        VisaApplicationWorkflowPanel::recordHistory($matter, 'Workflow details updated');

        return response()->json(['status' => true, 'message' => 'Saved.']);
    }

    public function storeTask(Request $request): JsonResponse
    {
        $matter = $this->visaMatterOrFail($request);
        if ($matter instanceof JsonResponse) {
            return $matter;
        }

        foreach (['due_date', 'officer_staff_id'] as $emptyable) {
            if ($request->exists($emptyable) && $request->input($emptyable) === '') {
                $request->merge([$emptyable => null]);
            }
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'task_type' => 'required|string|in:'.implode(',', VisaApplicationWorkflowPanel::taskTypes()),
            'due_date' => 'nullable|date',
            'officer_staff_id' => 'nullable|integer',
        ]);

        $task = VisaWorkflowTask::query()->create([
            'client_id' => (int) $matter->client_id,
            'client_matter_id' => (int) $matter->id,
            'title' => trim($validated['title']),
            'task_type' => $validated['task_type'],
            'due_date' => $validated['due_date'] ?? null,
            'officer_staff_id' => $validated['officer_staff_id'] ?? null,
            'is_done' => false,
            'created_by' => Auth::guard('admin')->id(),
        ]);

        VisaApplicationWorkflowPanel::recordHistory($matter, $task->task_type.' added: '.$task->title);

        return response()->json([
            'status' => true,
            'task' => $this->taskPayload($task->fresh('officer')),
        ]);
    }

    public function toggleTask(Request $request): JsonResponse
    {
        $matter = $this->visaMatterOrFail($request);
        if ($matter instanceof JsonResponse) {
            return $matter;
        }

        $task = $this->taskForMatter($matter, (int) $request->input('task_id'));
        if (! $task) {
            return response()->json(['status' => false, 'message' => 'Task not found.'], 404);
        }

        $task->is_done = ! $task->is_done;
        $task->save();

        VisaApplicationWorkflowPanel::recordHistory(
            $matter,
            'Task '.($task->is_done ? 'completed' : 'reopened').': '.$task->title
        );

        return response()->json([
            'status' => true,
            'task' => $this->taskPayload($task->fresh('officer')),
        ]);
    }

    public function destroyTask(Request $request): JsonResponse
    {
        $matter = $this->visaMatterOrFail($request);
        if ($matter instanceof JsonResponse) {
            return $matter;
        }

        $task = $this->taskForMatter($matter, (int) $request->input('task_id'));
        if (! $task) {
            return response()->json(['status' => false, 'message' => 'Task not found.'], 404);
        }

        $title = $task->title;
        $task->delete();
        VisaApplicationWorkflowPanel::recordHistory($matter, 'Task removed: '.$title);

        return response()->json(['status' => true]);
    }

    public function storeRequest(Request $request): JsonResponse
    {
        $matter = $this->visaMatterOrFail($request);
        if ($matter instanceof JsonResponse) {
            return $matter;
        }

        $stage = $this->currentStage($matter);
        $stageName = (string) ($stage?->name ?? '');
        $source = VisaApplicationWorkflowPanel::requestSourceForStage($stageName);
        if ($source === null) {
            return response()->json(['status' => false, 'message' => 'Requests can only be added on a request stage.'], 422);
        }

        $visaRequest = VisaWorkflowRequest::query()->create([
            'client_id' => (int) $matter->client_id,
            'client_matter_id' => (int) $matter->id,
            'stage_name' => $stageName,
            'status' => 'Open',
            'from_party' => $source,
            'request_type' => VisaApplicationWorkflowPanel::requestTypes()[0],
            'received_date' => now()->toDateString(),
            'extension' => 'None',
            'checks' => [],
            'created_by' => Auth::guard('admin')->id(),
        ]);

        VisaApplicationWorkflowPanel::recordHistory($matter, 'Request for further information received: '.$source);

        return response()->json([
            'status' => true,
            'message' => 'Request added. Enter the due date from the letter.',
            'request' => VisaApplicationWorkflowPanel::requestPayload($visaRequest),
        ]);
    }

    public function updateRequest(Request $request): JsonResponse
    {
        $matter = $this->visaMatterOrFail($request);
        if ($matter instanceof JsonResponse) {
            return $matter;
        }

        $visaRequest = $this->openRequestForCurrentStage($matter, (int) $request->input('request_id'));
        if ($visaRequest instanceof JsonResponse) {
            return $visaRequest;
        }

        foreach (['received', 'due', 'new_due', 'responded', 'ref'] as $emptyable) {
            if ($request->exists($emptyable) && $request->input($emptyable) === '') {
                $request->merge([$emptyable => $emptyable === 'ref' ? null : null]);
            }
        }

        $validated = $request->validate([
            'type' => 'nullable|string|in:'.implode(',', VisaApplicationWorkflowPanel::requestTypes()),
            'ref' => 'nullable|string|max:255',
            'received' => 'nullable|date',
            'due' => 'nullable|date',
            'extension' => 'nullable|string|in:'.implode(',', VisaApplicationWorkflowPanel::requestExtensions()),
            'new_due' => 'nullable|date',
            'responded' => 'nullable|date',
            'checks' => 'nullable|array',
        ]);

        if (array_key_exists('type', $validated) && $validated['type'] !== null) {
            $visaRequest->request_type = $validated['type'];
        }
        if (array_key_exists('ref', $validated)) {
            $visaRequest->request_ref = $validated['ref'];
        }
        if (array_key_exists('received', $validated)) {
            $visaRequest->received_date = $validated['received'];
        }
        if (array_key_exists('due', $validated)) {
            $visaRequest->due_date = $validated['due'];
        }
        if (array_key_exists('extension', $validated) && $validated['extension'] !== null) {
            $visaRequest->extension = $validated['extension'];
        }
        if (array_key_exists('new_due', $validated)) {
            $visaRequest->new_due_date = $validated['new_due'];
        }
        if (array_key_exists('responded', $validated)) {
            $visaRequest->responded_date = $validated['responded'];
        }
        if (array_key_exists('checks', $validated) && is_array($validated['checks'])) {
            $checks = is_array($visaRequest->checks) ? $visaRequest->checks : [];
            foreach (array_keys(VisaApplicationWorkflowPanel::requestChecks()) as $checkKey) {
                if (array_key_exists($checkKey, $validated['checks'])) {
                    $checks[$checkKey] = filter_var($validated['checks'][$checkKey], FILTER_VALIDATE_BOOLEAN);
                }
            }
            $visaRequest->checks = $checks;
        }

        $visaRequest->save();

        return response()->json([
            'status' => true,
            'request' => VisaApplicationWorkflowPanel::requestPayload($visaRequest->fresh()),
        ]);
    }

    public function completeRequest(Request $request): JsonResponse
    {
        $matter = $this->visaMatterOrFail($request);
        if ($matter instanceof JsonResponse) {
            return $matter;
        }

        $visaRequest = $this->openRequestForCurrentStage($matter, (int) $request->input('request_id'));
        if ($visaRequest instanceof JsonResponse) {
            return $visaRequest;
        }

        $payload = VisaApplicationWorkflowPanel::requestPayload($visaRequest);
        if (empty($payload['can_complete'])) {
            return response()->json(['status' => false, 'message' => 'Complete all request checks and dates first.'], 422);
        }

        $visaRequest->status = 'Completed';
        $visaRequest->save();

        $stage = $this->currentStage($matter);
        VisaApplicationWorkflowPanel::recordHistory(
            $matter,
            'Request completed ('.$visaRequest->request_type.'). Returned to '.((string) ($stage?->name ?? $visaRequest->stage_name))
        );

        return response()->json(['status' => true, 'message' => 'Request completed.']);
    }

    public function dismissRequest(Request $request): JsonResponse
    {
        $matter = $this->visaMatterOrFail($request);
        if ($matter instanceof JsonResponse) {
            return $matter;
        }

        $visaRequest = $this->openRequestForCurrentStage($matter, (int) $request->input('request_id'));
        if ($visaRequest instanceof JsonResponse) {
            return $visaRequest;
        }

        $visaRequest->status = 'No longer needed';
        $visaRequest->save();
        VisaApplicationWorkflowPanel::recordHistory($matter, 'Request marked no longer needed ('.$visaRequest->request_type.')');

        return response()->json(['status' => true, 'message' => 'Request marked no longer needed.']);
    }

    public function reopenStage(Request $request): JsonResponse
    {
        $matter = $this->visaMatterOrFail($request);
        if ($matter instanceof JsonResponse) {
            return $matter;
        }

        $stageId = (int) $request->input('workflow_stage_id');
        $stages = WorkflowStageNavigation::orderedStages(
            $matter->workflow_id ? (int) $matter->workflow_id : null,
            null
        );
        $target = $stages->firstWhere('id', $stageId);
        $current = $stages->firstWhere('id', (int) $matter->workflow_stage_id);

        if (! $target || ! $current) {
            return response()->json(['status' => false, 'message' => 'Stage not found.'], 404);
        }

        $targetIndex = WorkflowStageNavigation::indexOf($stages, (int) $target->id);
        $currentIndex = WorkflowStageNavigation::indexOf($stages, (int) $current->id);
        if ($targetIndex === null || $currentIndex === null || $targetIndex > $currentIndex) {
            return response()->json(['status' => false, 'message' => 'Only a completed stage can be reopened.'], 422);
        }

        $matter->workflow_stage_id = $target->id;
        $matter->save();
        VisaApplicationWorkflowPanel::recordHistory($matter, 'Reopened: '.$target->name);

        return response()->json([
            'status' => true,
            'message' => 'Stage reopened.',
            'stage_id' => $target->id,
            'stage_name' => $target->name,
        ]);
    }

    private function visaMatterOrFail(Request $request): ClientMatter|JsonResponse
    {
        $matterId = (int) $request->input('matter_id');
        $matter = ClientMatter::query()->find($matterId);
        if (! $matter) {
            return response()->json(['status' => false, 'message' => 'Client matter not found.'], 404);
        }

        if (! StaffClientVisibility::canAccessClientOrLead((int) $matter->client_id, Auth::guard('admin')->user())) {
            return response()->json(['status' => false, 'message' => 'Unauthorized.'], 403);
        }

        if (! VisaApplicationWorkflowPanel::matterUsesVisaWorkflow($matter)) {
            return response()->json(['status' => false, 'message' => 'This action is only available for Visa Application matters.'], 422);
        }

        return $matter;
    }

    private function currentStage(ClientMatter $matter): ?WorkflowStage
    {
        if (empty($matter->workflow_stage_id)) {
            return null;
        }

        return WorkflowStage::query()->find((int) $matter->workflow_stage_id);
    }

    private function taskForMatter(ClientMatter $matter, int $taskId): ?VisaWorkflowTask
    {
        return VisaWorkflowTask::query()
            ->where('id', $taskId)
            ->where('client_matter_id', $matter->id)
            ->first();
    }

    private function openRequestForCurrentStage(ClientMatter $matter, int $requestId): VisaWorkflowRequest|JsonResponse
    {
        $visaRequest = VisaWorkflowRequest::query()
            ->where('id', $requestId)
            ->where('client_matter_id', $matter->id)
            ->first();

        if (! $visaRequest) {
            return response()->json(['status' => false, 'message' => 'Request not found.'], 404);
        }

        if ($visaRequest->status !== 'Open') {
            return response()->json(['status' => false, 'message' => 'Only an open request can be updated.'], 422);
        }

        $stage = $this->currentStage($matter);
        if (! $stage || (string) $stage->name !== (string) $visaRequest->stage_name) {
            return response()->json(['status' => false, 'message' => 'This request can only be updated on its current stage.'], 422);
        }

        return $visaRequest;
    }

    /**
     * @return array<string, mixed>
     */
    private function taskPayload(?VisaWorkflowTask $task): array
    {
        if (! $task) {
            return [];
        }

        $officer = $task->officer
            ? trim(($task->officer->first_name ?? '').' '.($task->officer->last_name ?? ''))
            : '';

        return [
            'id' => (int) $task->id,
            'title' => (string) $task->title,
            'task_type' => (string) $task->task_type,
            'due_date' => $task->due_date ? $task->due_date->format('d/m/Y') : '',
            'due_date_iso' => $task->due_date ? $task->due_date->toDateString() : '',
            'officer' => $officer,
            'is_done' => (bool) $task->is_done,
        ];
    }
}
