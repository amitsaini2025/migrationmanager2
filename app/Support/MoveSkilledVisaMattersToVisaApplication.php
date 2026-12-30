<?php

namespace App\Support;

use App\Models\ActivitiesLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moves skilled visa client matters (189 / 190 / 191 / 491) onto the
 * Visa Application workflow at Nomination Decision, and logs the change.
 *
 * Other matter types and workflows are left unchanged.
 */
class MoveSkilledVisaMattersToVisaApplication
{
    /**
     * @var list<int>
     */
    public const MATTER_TYPE_IDS = [31, 32, 33, 34, 35, 71, 117];

    public const TARGET_STAGE_NAME = 'Nomination Decision';

    /**
     * @return list<object>
     */
    public static function mattersToMove(): array
    {
        if (! Schema::hasTable('client_matters')) {
            return [];
        }

        return DB::table('client_matters as cm')
            ->leftJoin('workflows as w', 'w.id', '=', 'cm.workflow_id')
            ->leftJoin('workflow_stages as s', 's.id', '=', 'cm.workflow_stage_id')
            ->whereIn('cm.sel_matter_id', self::MATTER_TYPE_IDS)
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

        $workflowId = self::visaWorkflowId();
        $stageId = $workflowId ? self::nominationDecisionStageId($workflowId) : null;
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

    public static function visaWorkflowId(): ?int
    {
        if (! Schema::hasTable('workflows')) {
            return null;
        }

        $id = DB::table('workflows')
            ->whereRaw('LOWER(TRIM(name)) = ?', ['visa application'])
            ->value('id');

        return $id ? (int) $id : null;
    }

    public static function nominationDecisionStageId(int $workflowId): ?int
    {
        if (! Schema::hasTable('workflow_stages')) {
            return null;
        }

        $id = DB::table('workflow_stages')
            ->where('workflow_id', $workflowId)
            ->whereRaw('LOWER(TRIM(name)) = ?', ['nomination decision'])
            ->orderByRaw('COALESCE(sort_order, id) ASC')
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

        DB::table('client_matters')
            ->where('id', $matter->id)
            ->whereIn('sel_matter_id', self::MATTER_TYPE_IDS)
            ->update([
                'workflow_id' => $workflowId,
                'workflow_stage_id' => $stageId,
                'updated_at' => now(),
            ]);

        self::reattachChecklistRows((int) $matter->id, $stageId);
        self::reattachFileNotes((int) $matter->id, $stageId);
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

    private static function reattachFileNotes(int $matterId, int $stageId): void
    {
        if (! Schema::hasTable('workflow_file_notes')) {
            return;
        }

        $notes = DB::table('workflow_file_notes')
            ->where('client_matter_id', $matterId)
            ->orderBy('id')
            ->get(['id']);

        $kept = false;
        foreach ($notes as $note) {
            if (! $kept) {
                DB::table('workflow_file_notes')
                    ->where('id', $note->id)
                    ->update([
                        'workflow_stage_id' => $stageId,
                        'updated_at' => now(),
                    ]);
                $kept = true;

                continue;
            }

            DB::table('workflow_file_notes')
                ->where('id', $note->id)
                ->delete();
        }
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
        $log->subject = $matterNo.' Workflow changed to '.VisaApplicationWorkflowStages::WORKFLOW_NAME;
        $log->description = 'Workflow changed from <b>'.e($fromWorkflow).'</b> to <b>'.e(VisaApplicationWorkflowStages::WORKFLOW_NAME).'</b>. Stage changed from <b>'.e($fromStage).'</b> to <b>'.e(self::TARGET_STAGE_NAME).'</b>.';
        $log->activity_type = 'stage';
        $log->use_for = 'matter';
        $log->task_status = 0;
        $log->pin = 0;
        $log->source = 'crm';
        $log->save();
    }
}
