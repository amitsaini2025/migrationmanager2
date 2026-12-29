<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\ClientMatter;
use App\Models\EoiWorkflowTask;
use App\Support\EoiRoiWorkflowPanel;
use App\Support\StaffClientVisibility;
use App\Support\WorkflowStageNavigation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EoiRoiWorkflowPanelController extends Controller
{
    public function saveFields(Request $request): JsonResponse
    {
        $matter = $this->eoiMatterOrFail($request);
        if ($matter instanceof JsonResponse) {
            return $matter;
        }

        $client = Admin::query()->find((int) $matter->client_id);
        if (! $client) {
            return response()->json(['status' => false, 'message' => 'Client not found.'], 404);
        }

        $validated = $request->validate([
            'followup_date' => 'nullable|date',
            'verified_by' => 'nullable|string|max:255',
            'update_trigger' => 'nullable|string|max:255',
            'invite_eoi_id' => 'nullable',
            'next_review' => 'nullable|date',
            'eois' => 'nullable|array',
        ]);

        EoiRoiWorkflowPanel::saveFields($matter, $client, $validated);
        EoiRoiWorkflowPanel::recordHistory($matter, 'Workflow details updated');

        return response()->json(['status' => true, 'message' => 'Saved.']);
    }

    public function storeTask(Request $request): JsonResponse
    {
        $matter = $this->eoiMatterOrFail($request);
        if ($matter instanceof JsonResponse) {
            return $matter;
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'task_type' => 'required|string|in:'.implode(',', EoiRoiWorkflowPanel::taskTypes()),
            'due_date' => 'nullable|date',
            'officer_staff_id' => 'nullable|integer',
        ]);

        $task = EoiWorkflowTask::query()->create([
            'client_id' => (int) $matter->client_id,
            'client_matter_id' => (int) $matter->id,
            'title' => trim($validated['title']),
            'task_type' => $validated['task_type'],
            'due_date' => $validated['due_date'] ?? null,
            'officer_staff_id' => $validated['officer_staff_id'] ?? null,
            'is_done' => false,
            'created_by' => Auth::guard('admin')->id(),
        ]);

        EoiRoiWorkflowPanel::recordHistory($matter, $task->task_type.' added: '.$task->title);

        return response()->json([
            'status' => true,
            'task' => $this->taskPayload($task->fresh('officer')),
        ]);
    }

    public function toggleTask(Request $request): JsonResponse
    {
        $matter = $this->eoiMatterOrFail($request);
        if ($matter instanceof JsonResponse) {
            return $matter;
        }

        $task = $this->taskForMatter($matter, (int) $request->input('task_id'));
        if (! $task) {
            return response()->json(['status' => false, 'message' => 'Task not found.'], 404);
        }

        $task->is_done = ! $task->is_done;
        $task->save();

        EoiRoiWorkflowPanel::recordHistory(
            $matter,
            $task->task_type.' '.($task->is_done ? 'completed' : 'reopened').': '.$task->title
        );

        return response()->json([
            'status' => true,
            'task' => $this->taskPayload($task->fresh('officer')),
        ]);
    }

    public function destroyTask(Request $request): JsonResponse
    {
        $matter = $this->eoiMatterOrFail($request);
        if ($matter instanceof JsonResponse) {
            return $matter;
        }

        $task = $this->taskForMatter($matter, (int) $request->input('task_id'));
        if (! $task) {
            return response()->json(['status' => false, 'message' => 'Task not found.'], 404);
        }

        $title = $task->title;
        $type = $task->task_type;
        $task->delete();
        EoiRoiWorkflowPanel::recordHistory($matter, $type.' removed: '.$title);

        return response()->json(['status' => true]);
    }

    public function reopenStage(Request $request): JsonResponse
    {
        $matter = $this->eoiMatterOrFail($request);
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
        EoiRoiWorkflowPanel::recordHistory($matter, 'Reopened: '.$target->name);

        return response()->json([
            'status' => true,
            'message' => 'Stage reopened.',
            'stage_id' => $target->id,
            'stage_name' => $target->name,
        ]);
    }

    private function eoiMatterOrFail(Request $request): ClientMatter|JsonResponse
    {
        $matterId = (int) $request->input('matter_id');
        $matter = ClientMatter::query()->find($matterId);
        if (! $matter) {
            return response()->json(['status' => false, 'message' => 'Client matter not found.'], 404);
        }

        if (! StaffClientVisibility::canAccessClientOrLead((int) $matter->client_id, Auth::guard('admin')->user())) {
            return response()->json(['status' => false, 'message' => 'Unauthorized.'], 403);
        }

        if (! EoiRoiWorkflowPanel::matterUsesEoiWorkflow($matter)) {
            return response()->json(['status' => false, 'message' => 'This action is only available for EOI / ROI matters.'], 422);
        }

        return $matter;
    }

    private function taskForMatter(ClientMatter $matter, int $taskId): ?EoiWorkflowTask
    {
        return EoiWorkflowTask::query()
            ->where('id', $taskId)
            ->where('client_matter_id', $matter->id)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function taskPayload(?EoiWorkflowTask $task): array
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
            'officer' => $officer,
            'is_done' => (bool) $task->is_done,
        ];
    }
}
