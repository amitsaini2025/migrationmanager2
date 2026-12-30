<?php

namespace App\Support;

use App\Models\ActivitiesLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moves Expression Of Interest client matters that are still on the General
 * workflow onto EOI /ROI at Checklist & Initial Email Sent, and logs the change.
 *
 * Other matter types, and EOI files already on another workflow, are left unchanged.
 */
class MoveEoiMattersFromGeneralToEoiRoi
{
    public const MATTER_TYPE_TITLE = 'Expression Of Interest';

    public const TARGET_STAGE_NAME = 'Checklist & Initial Email Sent';

    /**
     * @return list<object>
     */
    public static function mattersToMove(): array
    {
        if (! Schema::hasTable('client_matters') || ! Schema::hasTable('matters')) {
            return [];
        }

        $matterTypeIds = self::eoiMatterTypeIds();
        $generalWorkflowId = self::generalWorkflowId();

        if ($matterTypeIds === [] || ! $generalWorkflowId) {
            return [];
        }

        return DB::table('client_matters as cm')
            ->leftJoin('workflows as w', 'w.id', '=', 'cm.workflow_id')
            ->leftJoin('workflow_stages as s', 's.id', '=', 'cm.workflow_stage_id')
            ->whereIn('cm.sel_matter_id', $matterTypeIds)
            ->where('cm.workflow_id', $generalWorkflowId)
            ->orderBy('cm.id')
            ->get([
                'cm.id',
                'cm.client_id',
                'cm.client_unique_matter_no',
                'cm.sel_matter_id',
                'cm.workflow_id',
                'cm.workflow_stage_id',
                'cm.matter_status',
                'w.name as workflow_name',
                's.name as stage_name',
            ])
            ->all();
    }

    /**
     * @return array{moved: int, skipped: int, failed: int}
     */
    public static function apply(): array
    {
        $result = ['moved' => 0, 'skipped' => 0, 'failed' => 0];

        $workflowId = self::eoiWorkflowId();
        $stageId = $workflowId ? self::targetStageId($workflowId) : null;
        if (! $workflowId || ! $stageId) {
            $result['failed'] = count(self::mattersToMove());

            return $result;
        }

        foreach (self::mattersToMove() as $matter) {
            if (self::alreadyOnTarget($matter, $workflowId, $stageId)) {
                $result['skipped']++;

                continue;
            }

            try {
                DB::transaction(function () use ($matter, $workflowId, $stageId) {
                    self::moveMatter($matter, $workflowId, $stageId);
                });
                $result['moved']++;
            } catch (\Throwable) {
                $result['failed']++;
            }
        }

        return $result;
    }

    /**
     * @return list<int>
     */
    public static function eoiMatterTypeIds(): array
    {
        if (! Schema::hasTable('matters')) {
            return [];
        }

        return DB::table('matters')
            ->whereRaw('LOWER(TRIM(title)) = ?', [mb_strtolower(self::MATTER_TYPE_TITLE)])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public static function generalWorkflowId(): ?int
    {
        return self::workflowIdByName((string) config('workflow.default_workflow_name', 'General'));
    }

    public static function eoiWorkflowId(): ?int
    {
        return self::workflowIdByName(EoiRoiWorkflowStages::WORKFLOW_NAME);
    }

    public static function targetStageId(int $workflowId): ?int
    {
        if (! Schema::hasTable('workflow_stages')) {
            return null;
        }

        $id = DB::table('workflow_stages')
            ->where('workflow_id', $workflowId)
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(self::TARGET_STAGE_NAME)])
            ->orderByRaw('COALESCE(sort_order, id) ASC')
            ->value('id');

        return $id ? (int) $id : null;
    }

    private static function workflowIdByName(string $workflowName): ?int
    {
        if (! Schema::hasTable('workflows')) {
            return null;
        }

        $workflowName = trim($workflowName);
        if ($workflowName === '') {
            return null;
        }

        $id = DB::table('workflows')
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($workflowName)])
            ->value('id');

        return $id ? (int) $id : null;
    }

    private static function alreadyOnTarget(object $matter, int $workflowId, int $stageId): bool
    {
        return (int) ($matter->workflow_id ?? 0) === $workflowId
            && (int) ($matter->workflow_stage_id ?? 0) === $stageId;
    }

    private static function moveMatter(object $matter, int $workflowId, int $stageId): void
    {
        $fromWorkflow = trim((string) ($matter->workflow_name ?? '')) ?: 'none';
        $fromStage = trim((string) ($matter->stage_name ?? '')) ?: 'none';
        $matterTypeIds = self::eoiMatterTypeIds();
        $generalWorkflowId = self::generalWorkflowId();

        $updated = DB::table('client_matters')
            ->where('id', $matter->id)
            ->whereIn('sel_matter_id', $matterTypeIds)
            ->where('workflow_id', $generalWorkflowId)
            ->update([
                'workflow_id' => $workflowId,
                'workflow_stage_id' => $stageId,
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            throw new \RuntimeException('Expression Of Interest matter '.$matter->id.' was not on the General workflow.');
        }

        self::reattachChecklistRows((int) $matter->id, $stageId);
        self::reattachFileNote((int) $matter->id, $stageId);
        self::logActivity($matter, $fromWorkflow, $fromStage);

        if (Schema::hasTable('workflow_stage_checklists') || Schema::hasTable('workflow_stage_portal_tasklists')) {
            WorkflowStageChecklistSync::ensureSeededForMatter((int) $matter->id);
        }
    }

    private static function reattachChecklistRows(int $matterId, int $stageId): void
    {
        if (! Schema::hasTable('cp_doc_checklists')) {
            return;
        }

        $payload = [
            'wf_stage' => self::TARGET_STAGE_NAME,
            'updated_at' => now(),
        ];

        if (Schema::hasColumn('cp_doc_checklists', 'wf_stage_id')) {
            $payload['wf_stage_id'] = $stageId;
        }

        DB::table('cp_doc_checklists')
            ->where('client_matter_id', $matterId)
            ->update($payload);
    }

    private static function reattachFileNote(int $matterId, int $stageId): void
    {
        if (! Schema::hasTable('workflow_file_notes')) {
            return;
        }

        $targetExists = DB::table('workflow_file_notes')
            ->where('client_matter_id', $matterId)
            ->where('workflow_stage_id', $stageId)
            ->exists();

        if ($targetExists) {
            return;
        }

        $noteId = DB::table('workflow_file_notes')
            ->where('client_matter_id', $matterId)
            ->orderByDesc('id')
            ->value('id');

        if (! $noteId) {
            return;
        }

        DB::table('workflow_file_notes')
            ->where('id', $noteId)
            ->update([
                'workflow_stage_id' => $stageId,
                'updated_at' => now(),
            ]);
    }

    private static function logActivity(object $matter, string $fromWorkflow, string $fromStage): void
    {
        if (! Schema::hasTable('activities_logs')) {
            return;
        }

        $matterNo = trim((string) ($matter->client_unique_matter_no ?? ''));
        if ($matterNo === '') {
            $matterNo = 'ID:'.$matter->id;
        }

        $log = new ActivitiesLog;
        $log->client_id = $matter->client_id;
        $log->created_by = null;
        $log->subject = $matterNo.' Workflow changed to '.EoiRoiWorkflowStages::WORKFLOW_NAME;
        $log->description = 'Workflow changed from <b>'.e($fromWorkflow).'</b> to <b>'.e(EoiRoiWorkflowStages::WORKFLOW_NAME).'</b>. Stage changed from <b>'.e($fromStage).'</b> to <b>'.e(self::TARGET_STAGE_NAME).'</b>.';
        $log->activity_type = 'stage';
        $log->use_for = 'matter';
        $log->task_status = 0;
        $log->pin = 0;
        $log->source = 'crm';
        $log->save();
    }
}
