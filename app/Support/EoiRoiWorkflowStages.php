<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * EOI / ROI workflow stages from the approved HTML checklist.
 *
 * Other workflows keep their own stage rows. Matters that currently point at
 * an EOI stage while belonging to another workflow are moved onto that
 * workflow's matching stage before the EOI list is replaced.
 */
class EoiRoiWorkflowStages
{
    public const WORKFLOW_NAME = 'EOI /ROI';

    /**
     * @return list<string>
     */
    public static function htmlStageNames(): array
    {
        return [
            'Checklist & Initial Email Sent',
            'Agreement Signed & Payment Requested',
            'Documents & Payment Received',
            'EOI & ROI Preparation',
            'Senior Agent Verification',
            'EOI Submitted',
            'ROI Submitted',
            'Awaiting Invitation & Monitoring',
            'Update Required',
            'Invitation Received',
            'Ready to Close',
            'File Closed',
        ];
    }

    /**
     * Group headings from the EOI / ROI workflow HTML.
     *
     * @return array<string, string>
     */
    public static function stageGroupHeadings(): array
    {
        return [
            'Checklist & Initial Email Sent' => 'Client onboarding',
            'Agreement Signed & Payment Requested' => 'Client onboarding',
            'Documents & Payment Received' => 'Client onboarding',
            'EOI & ROI Preparation' => 'Preparation & verification',
            'Senior Agent Verification' => 'Preparation & verification',
            'EOI Submitted' => 'Submission & monitoring',
            'ROI Submitted' => 'Submission & monitoring',
            'Awaiting Invitation & Monitoring' => 'Submission & monitoring',
            'Update Required' => 'Submission & monitoring',
            'Invitation Received' => 'Invitation & closure',
            'Ready to Close' => 'Invitation & closure',
            'File Closed' => 'Invitation & closure',
        ];
    }

    /**
     * Checklist items from the EOI / ROI workflow HTML, keyed by stage name.
     *
     * @return array<string, list<string>>
     */
    public static function htmlChecklistItems(): array
    {
        return [
            'Checklist & Initial Email Sent' => [
                'Document checklist sent',
                'Cost agreement sent',
                'First email sent',
                'Follow-up date recorded',
            ],
            'Agreement Signed & Payment Requested' => [
                'Cost agreement signed by client',
                'Payment & outstanding documents requested',
            ],
            'Documents & Payment Received' => [
                'Payment verified by accounts',
                'Receipt issued and saved',
                'All required documents received',
                'Documents checked and filed',
            ],
            'EOI & ROI Preparation' => [
                'EOI draft prepared',
            ],
            'Senior Agent Verification' => [
                'Points and evidence verified',
                'Occupation and skills assessment verified',
                'EOI details verified',
                'Corrections resolved / none required',
                'Senior approval recorded',
            ],
            'EOI Submitted' => [
                'EOI submitted',
                'EOI confirmation saved',
                'Client notified in writing',
            ],
            'ROI Submitted' => [
                'State ROI requirements reviewed',
                'ROI draft prepared',
                'ROI submitted to state / territory',
                'ROI confirmation saved',
                'Client notified in writing',
            ],
            'Awaiting Invitation & Monitoring' => [
                'EOI / ROI status checked',
                'Document validity and expiry dates reviewed',
                'Points and age changes checked',
            ],
            'Update Required' => [
                'Updated documents / request details received',
                'Revised points and eligibility verified',
                'Senior verification and client approval recorded',
                'EOI updated / no EOI change required',
                'ROI updated / no ROI change required',
                'Confirmations saved and client notified',
            ],
            'Invitation Received' => [
                'Invitation saved to file',
                'Client notified',
                'Deadline and next steps recorded',
                'Responsible person / handover assigned',
            ],
            'Ready to Close' => [
                'Invitation outcome confirmed with client',
                'Records and confirmations filed',
                'Outstanding actions resolved or accepted by handover owner',
                'Closing email prepared & sent',
            ],
            'File Closed' => [
                'Client documents returned / handled per instructions',
                'Records stored securely',
                'Closure communication saved',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function htmlChecklistItemsForStage(?string $stageName): array
    {
        $normalized = self::normalize($stageName);
        if ($normalized === '') {
            return [];
        }

        foreach (self::htmlChecklistItems() as $stage => $items) {
            if (self::normalize($stage) === $normalized) {
                return $items;
            }
        }

        return [];
    }

    /**
     * Pending-from labels and completion rules from the EOI / ROI workflow HTML.
     *
     * @return array<string, array{pending_from: string, completion_rule: string, file_note_section: bool}>
     */
    public static function htmlStageDisplay(): array
    {
        return [
            'Checklist & Initial Email Sent' => [
                'pending_from' => 'Team',
                'completion_rule' => 'Send the checklist, cost agreement and first email, then record the follow-up date.',
                'file_note_section' => true,
            ],
            'Agreement Signed & Payment Requested' => [
                'pending_from' => 'Client / Team',
                'completion_rule' => 'Receive the signed cost agreement before requesting documents and payment.',
                'file_note_section' => true,
            ],
            'Documents & Payment Received' => [
                'pending_from' => 'Accounts / Team',
                'completion_rule' => 'Verify payment and confirm all required documents are received, checked and filed.',
                'file_note_section' => true,
            ],
            'EOI & ROI Preparation' => [
                'pending_from' => 'Case officer',
                'completion_rule' => 'Prepare the EOI draft and confirm whether a state ROI is required.',
                'file_note_section' => true,
            ],
            'Senior Agent Verification' => [
                'pending_from' => 'Senior migration agent',
                'completion_rule' => 'A senior agent verifies points, occupation, skills assessment and the EOI draft before submission.',
                'file_note_section' => true,
            ],
            'EOI Submitted' => [
                'pending_from' => 'Team',
                'completion_rule' => 'Submit the EOI, save the confirmation and notify the client in writing.',
                'file_note_section' => true,
            ],
            'ROI Submitted' => [
                'pending_from' => 'Team',
                'completion_rule' => 'Review the state requirements, prepare and submit the ROI, save the confirmation and notify the client in writing.',
                'file_note_section' => true,
            ],
            'Awaiting Invitation & Monitoring' => [
                'pending_from' => 'Team / Authority',
                'completion_rule' => 'Review the EOI and ROI every 3 months. Choose Update required for a document expiry or request, or Invitation received when invited.',
                'file_note_section' => true,
            ],
            'Update Required' => [
                'pending_from' => 'Client / Team',
                'completion_rule' => 'Verify the new evidence, update the EOI / ROI and return to monitoring.',
                'file_note_section' => true,
            ],
            'Invitation Received' => [
                'pending_from' => 'Team',
                'completion_rule' => 'Record the invitation, notify the client and assign the next action before closure.',
                'file_note_section' => true,
            ],
            'Ready to Close' => [
                'pending_from' => 'Team',
                'completion_rule' => 'Confirm the outcome, final records and handover. Resolve or hand over any open actions, then send the closing email.',
                'file_note_section' => true,
            ],
            'File Closed' => [
                'pending_from' => 'Team',
                'completion_rule' => 'Complete the closure checks, then close the file.',
                'file_note_section' => true,
            ],
        ];
    }

    /**
     * @return array{pending_from: string, completion_rule: string, file_note_section: bool}|null
     */
    public static function htmlStageDisplayFor(?string $stageName): ?array
    {
        $normalized = self::normalize($stageName);
        if ($normalized === '') {
            return null;
        }

        foreach (self::htmlStageDisplay() as $stage => $meta) {
            if (self::normalize($stage) === $normalized) {
                return $meta;
            }
        }

        return null;
    }

    public static function isEoiRoiWorkflowName(?string $workflowName): bool
    {
        return self::normalize($workflowName) === self::normalize(self::WORKFLOW_NAME);
    }

    /**
     * Current EOI / ROI workflow stages for sheet filters, keyed by stage id.
     *
     * @return array<int, string>
     */
    public static function sheetFilterStages(): array
    {
        if (! Schema::hasTable('workflows') || ! Schema::hasTable('workflow_stages')) {
            return [];
        }

        $workflowId = self::eoiWorkflowId();
        if (! $workflowId) {
            return [];
        }

        return DB::table('workflow_stages')
            ->where('workflow_id', $workflowId)
            ->orderByRaw('COALESCE(sort_order, id) ASC')
            ->pluck('name', 'id')
            ->mapWithKeys(fn ($name, $id) => [(int) $id => (string) $name])
            ->all();
    }

    public static function groupHeading(?string $stageName): ?string
    {
        $normalized = self::normalize($stageName);
        if ($normalized === '') {
            return null;
        }

        foreach (self::stageGroupHeadings() as $stage => $heading) {
            if (self::normalize($stage) === $normalized) {
                return $heading;
            }
        }

        return null;
    }

    public static function alertSeverityLabel(int $severity): string
    {
        return match ($severity) {
            3 => 'Urgent',
            2 => 'Soon',
            default => 'Check',
        };
    }

    public static function alertSeverityClass(int $severity): string
    {
        return match ($severity) {
            3 => 'urgent',
            2 => 'soon',
            default => 'check',
        };
    }

    public static function mapOldEoiStageToHtml(?string $stageName): string
    {
        $normalized = self::normalize($stageName);

        return match ($normalized) {
            'checklist & initial email sent', 'checklist' => 'Checklist & Initial Email Sent',
            'cost agreement, form 956 and first email sent',
            'cost agreement, form 956 and first email sent1',
            'cost agreement, form 956 received',
            'agreement signed & payment requested' => 'Agreement Signed & Payment Requested',
            'pending documents and payment requested',
            'documents & payment received' => 'Documents & Payment Received',
            'documents completed and preparing for lodgement',
            'eoi draft application sent for confirmation',
            'roi draft sent to client',
            'eoi & roi preparation' => 'EOI & ROI Preparation',
            'verification: payment, service agreement, forms',
            'senior agent verification' => 'Senior Agent Verification',
            'eoi submitted' => 'EOI Submitted',
            'roi submitted' => 'ROI Submitted',
            'application lodged',
            'awaiting invitation & monitoring' => 'Awaiting Invitation & Monitoring',
            'immi request received',
            'update required' => 'Update Required',
            'decision received',
            'invitation received' => 'Invitation Received',
            'ready to close' => 'Ready to Close',
            'file closed' => 'File Closed',
            default => 'Checklist & Initial Email Sent',
        };
    }

    /**
     * Map an EOI stage name onto a stage that exists on another workflow.
     *
     * @param  list<string>  $targetStageNames
     */
    public static function mapEoiStageOntoWorkflow(?string $eoiStageName, array $targetStageNames): ?string
    {
        $normalizedTargets = [];
        foreach ($targetStageNames as $targetStageName) {
            $normalizedTargets[self::normalize($targetStageName)] = $targetStageName;
        }

        $eoiNormalized = self::normalize($eoiStageName);
        if ($eoiNormalized !== '' && isset($normalizedTargets[$eoiNormalized])) {
            return $normalizedTargets[$eoiNormalized];
        }

        $aliases = [
            'checklist & initial email sent' => ['checklist', 'checklist & agreement sent'],
            'cost agreement, form 956 and first email sent' => [
                'cost agreement, form 956 and first email sent1',
                'cost agreement and first email sent',
            ],
            'eoi draft application sent for confirmation' => [
                'ready for lodgement/draft application sent for confirmation',
                'ready for lodgement',
            ],
            'roi draft sent to client' => [
                'ready for lodgement/draft application sent for confirmation',
                'draft application confirmation received',
            ],
        ];

        foreach ($aliases[$eoiNormalized] ?? [] as $alias) {
            if (isset($normalizedTargets[$alias])) {
                return $normalizedTargets[$alias];
            }
        }

        return $targetStageNames[0] ?? null;
    }

    public static function apply(): void
    {
        if (! Schema::hasTable('workflows') || ! Schema::hasTable('workflow_stages') || ! Schema::hasTable('client_matters')) {
            return;
        }

        $workflowId = self::eoiWorkflowId();
        if (! $workflowId) {
            return;
        }

        DB::transaction(function () use ($workflowId) {
            self::moveForeignPointersOffEoiStages($workflowId);

            if (self::eoiWorkflowAlreadyHasHtmlStages($workflowId)) {
                return;
            }

            $oldStages = DB::table('workflow_stages')
                ->where('workflow_id', $workflowId)
                ->orderByRaw('COALESCE(sort_order, id) ASC')
                ->get(['id', 'name']);

            $newStageIdsByName = self::insertHtmlStages($workflowId);
            self::remapEoiWorkflowMatters($workflowId, $oldStages, $newStageIdsByName);
            self::remapEoiChecklistRows($oldStages, $newStageIdsByName);
            self::remapEoiFileNotes($oldStages, $newStageIdsByName);
            self::deleteUnusedOldEoiStages($workflowId, $oldStages->pluck('id')->all());
        });

        self::applyHtmlChecklists();
    }

    /**
     * Add the HTML checklist templates to the EOI /ROI workflow only,
     * then copy them onto matters that already use that workflow.
     */
    public static function applyHtmlChecklists(): void
    {
        if (
            ! Schema::hasTable('workflows')
            || ! Schema::hasTable('workflow_stages')
            || ! Schema::hasTable('workflow_stage_checklists')
        ) {
            return;
        }

        $workflowId = self::eoiWorkflowId();
        if (! $workflowId) {
            return;
        }

        $stagesByName = DB::table('workflow_stages')
            ->where('workflow_id', $workflowId)
            ->get(['id', 'name'])
            ->keyBy(fn ($stage) => self::normalize((string) $stage->name));

        $now = now();

        foreach (self::htmlChecklistItems() as $stageName => $items) {
            $stage = $stagesByName->get(self::normalize($stageName));
            if (! $stage) {
                continue;
            }

            foreach ($items as $index => $label) {
                $normalizedLabel = self::normalize($label);
                $exists = DB::table('workflow_stage_checklists')
                    ->where('workflow_id', $workflowId)
                    ->where('workflow_stage_id', $stage->id)
                    ->whereRaw('LOWER(TRIM(name)) = ?', [$normalizedLabel])
                    ->exists();

                if ($exists) {
                    continue;
                }

                DB::table('workflow_stage_checklists')->insert([
                    'workflow_id' => $workflowId,
                    'workflow_stage_id' => $stage->id,
                    'name' => $label,
                    'description' => null,
                    'allow_client' => false,
                    'is_required' => true,
                    'sort_order' => $index + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        if (Schema::hasTable('client_matters') && Schema::hasTable('cp_doc_checklists')) {
            WorkflowStageChecklistSync::ensureSeededForWorkflow($workflowId);
        }
    }

    private static function eoiWorkflowId(): ?int
    {
        $id = DB::table('workflows')
            ->whereRaw('LOWER(TRIM(name)) = ?', [self::normalize(self::WORKFLOW_NAME)])
            ->value('id');

        return $id ? (int) $id : null;
    }

    private static function eoiWorkflowAlreadyHasHtmlStages(int $workflowId): bool
    {
        $current = DB::table('workflow_stages')
            ->where('workflow_id', $workflowId)
            ->orderByRaw('COALESCE(sort_order, id) ASC')
            ->pluck('name')
            ->map(fn ($name) => self::normalize((string) $name))
            ->values()
            ->all();

        $expected = array_map(fn (string $name) => self::normalize($name), self::htmlStageNames());

        return $current === $expected;
    }

    private static function moveForeignPointersOffEoiStages(int $eoiWorkflowId): void
    {
        $eoiStages = DB::table('workflow_stages')
            ->where('workflow_id', $eoiWorkflowId)
            ->get(['id', 'name'])
            ->keyBy('id');

        if ($eoiStages->isEmpty()) {
            return;
        }

        $eoiStageIds = $eoiStages->keys()->all();

        $foreignMatters = DB::table('client_matters')
            ->whereIn('workflow_stage_id', $eoiStageIds)
            ->where(function ($query) use ($eoiWorkflowId) {
                $query->whereNull('workflow_id')
                    ->orWhere('workflow_id', '!=', $eoiWorkflowId);
            })
            ->get(['id', 'workflow_id', 'workflow_stage_id']);

        foreach ($foreignMatters as $matter) {
            $targetWorkflowId = $matter->workflow_id ? (int) $matter->workflow_id : self::generalWorkflowId();
            if (! $targetWorkflowId) {
                continue;
            }

            $oldStageName = (string) ($eoiStages[$matter->workflow_stage_id]->name ?? '');
            $targetStageId = self::matchingStageIdForWorkflow($targetWorkflowId, $oldStageName);
            if (! $targetStageId) {
                continue;
            }

            DB::table('client_matters')
                ->where('id', $matter->id)
                ->update([
                    'workflow_id' => $targetWorkflowId,
                    'workflow_stage_id' => $targetStageId,
                    'updated_at' => now(),
                ]);
        }

        if (! Schema::hasTable('cp_doc_checklists')) {
            return;
        }

        $foreignChecklists = DB::table('cp_doc_checklists as c')
            ->leftJoin('client_matters as cm', 'c.client_matter_id', '=', 'cm.id')
            ->whereIn('c.wf_stage_id', $eoiStageIds)
            ->where(function ($query) use ($eoiWorkflowId) {
                $query->whereNull('cm.workflow_id')
                    ->orWhere('cm.workflow_id', '!=', $eoiWorkflowId);
            })
            ->get(['c.id', 'c.wf_stage', 'c.wf_stage_id', 'cm.workflow_id']);

        foreach ($foreignChecklists as $checklist) {
            $targetWorkflowId = $checklist->workflow_id ? (int) $checklist->workflow_id : self::generalWorkflowId();
            if (! $targetWorkflowId) {
                continue;
            }

            $oldStageName = (string) ($eoiStages[$checklist->wf_stage_id]->name ?? $checklist->wf_stage);
            $targetStage = self::matchingStageForWorkflow($targetWorkflowId, $oldStageName);
            if (! $targetStage) {
                continue;
            }

            DB::table('cp_doc_checklists')
                ->where('id', $checklist->id)
                ->update([
                    'wf_stage_id' => $targetStage->id,
                    'wf_stage' => $targetStage->name,
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * @return array<string, int>
     */
    private static function insertHtmlStages(int $workflowId): array
    {
        $now = now();
        $idsByName = [];

        foreach (self::htmlStageNames() as $index => $stageName) {
            $idsByName[$stageName] = (int) DB::table('workflow_stages')->insertGetId([
                'name' => $stageName,
                'workflow_id' => $workflowId,
                'sort_order' => $index + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return $idsByName;
    }

    /**
     * @param  Collection<int, object>  $oldStages
     * @param  array<string, int>  $newStageIdsByName
     */
    private static function remapEoiWorkflowMatters(int $workflowId, $oldStages, array $newStageIdsByName): void
    {
        $oldNamesById = $oldStages->pluck('name', 'id');
        $firstNewStageId = $newStageIdsByName[self::htmlStageNames()[0]];

        $matters = DB::table('client_matters')
            ->where('workflow_id', $workflowId)
            ->get(['id', 'workflow_stage_id']);

        foreach ($matters as $matter) {
            $oldName = (string) ($oldNamesById[$matter->workflow_stage_id] ?? '');
            $newName = self::mapOldEoiStageToHtml($oldName !== '' ? $oldName : null);
            $newStageId = $newStageIdsByName[$newName] ?? $firstNewStageId;

            DB::table('client_matters')
                ->where('id', $matter->id)
                ->update([
                    'workflow_stage_id' => $newStageId,
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * @param  Collection<int, object>  $oldStages
     * @param  array<string, int>  $newStageIdsByName
     */
    private static function remapEoiChecklistRows($oldStages, array $newStageIdsByName): void
    {
        if (! Schema::hasTable('cp_doc_checklists')) {
            return;
        }

        $oldIds = $oldStages->pluck('id')->all();
        $oldNamesById = $oldStages->pluck('name', 'id');

        $rows = DB::table('cp_doc_checklists')
            ->whereIn('wf_stage_id', $oldIds)
            ->get(['id', 'wf_stage', 'wf_stage_id']);

        foreach ($rows as $row) {
            $oldName = (string) ($oldNamesById[$row->wf_stage_id] ?? $row->wf_stage);
            $newName = self::mapOldEoiStageToHtml($oldName);
            $newStageId = $newStageIdsByName[$newName] ?? null;
            if (! $newStageId) {
                continue;
            }

            DB::table('cp_doc_checklists')
                ->where('id', $row->id)
                ->update([
                    'wf_stage' => $newName,
                    'wf_stage_id' => $newStageId,
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * @param  Collection<int, object>  $oldStages
     * @param  array<string, int>  $newStageIdsByName
     */
    private static function remapEoiFileNotes($oldStages, array $newStageIdsByName): void
    {
        if (! Schema::hasTable('workflow_file_notes')) {
            return;
        }

        $oldIds = $oldStages->pluck('id')->all();
        $oldNamesById = $oldStages->pluck('name', 'id');

        $notes = DB::table('workflow_file_notes')
            ->whereIn('workflow_stage_id', $oldIds)
            ->get(['id', 'client_matter_id', 'workflow_stage_id']);

        foreach ($notes as $note) {
            $oldName = (string) ($oldNamesById[$note->workflow_stage_id] ?? '');
            $newName = self::mapOldEoiStageToHtml($oldName);
            $newStageId = $newStageIdsByName[$newName] ?? null;
            if (! $newStageId) {
                continue;
            }

            $alreadyExists = DB::table('workflow_file_notes')
                ->where('client_matter_id', $note->client_matter_id)
                ->where('workflow_stage_id', $newStageId)
                ->where('id', '!=', $note->id)
                ->exists();

            if ($alreadyExists) {
                continue;
            }

            DB::table('workflow_file_notes')
                ->where('id', $note->id)
                ->update([
                    'workflow_stage_id' => $newStageId,
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * @param  list<int>  $oldStageIds
     */
    private static function deleteUnusedOldEoiStages(int $workflowId, array $oldStageIds): void
    {
        if ($oldStageIds === []) {
            return;
        }

        $stillUsed = DB::table('client_matters')
            ->whereIn('workflow_stage_id', $oldStageIds)
            ->exists();

        if ($stillUsed) {
            return;
        }

        if (Schema::hasTable('cp_doc_checklists') && DB::table('cp_doc_checklists')->whereIn('wf_stage_id', $oldStageIds)->exists()) {
            return;
        }

        if (Schema::hasTable('workflow_file_notes') && DB::table('workflow_file_notes')->whereIn('workflow_stage_id', $oldStageIds)->exists()) {
            return;
        }

        if (Schema::hasTable('workflow_stage_checklists')) {
            DB::table('workflow_stage_checklists')
                ->where('workflow_id', $workflowId)
                ->whereIn('workflow_stage_id', $oldStageIds)
                ->delete();
        }

        if (Schema::hasTable('workflow_stage_portal_tasklists')) {
            DB::table('workflow_stage_portal_tasklists')
                ->where('workflow_id', $workflowId)
                ->whereIn('workflow_stage_id', $oldStageIds)
                ->delete();
        }

        DB::table('workflow_stages')
            ->where('workflow_id', $workflowId)
            ->whereIn('id', $oldStageIds)
            ->delete();
    }

    private static function matchingStageIdForWorkflow(int $workflowId, string $eoiStageName): ?int
    {
        $stage = self::matchingStageForWorkflow($workflowId, $eoiStageName);

        return $stage ? (int) $stage->id : null;
    }

    private static function matchingStageForWorkflow(int $workflowId, string $eoiStageName): ?object
    {
        $stages = DB::table('workflow_stages')
            ->where('workflow_id', $workflowId)
            ->orderByRaw('COALESCE(sort_order, id) ASC')
            ->get(['id', 'name']);

        if ($stages->isEmpty()) {
            return null;
        }

        $targetName = self::mapEoiStageOntoWorkflow($eoiStageName, $stages->pluck('name')->all());
        if (! $targetName) {
            return $stages->first();
        }

        return $stages->first(
            fn ($stage) => self::normalize((string) $stage->name) === self::normalize($targetName)
        ) ?? $stages->first();
    }

    private static function generalWorkflowId(): ?int
    {
        $id = DB::table('workflows')
            ->whereRaw('LOWER(TRIM(name)) = ?', ['general'])
            ->value('id');

        return $id ? (int) $id : null;
    }

    private static function normalize(?string $value): string
    {
        return Str::lower(trim((string) $value));
    }
}
