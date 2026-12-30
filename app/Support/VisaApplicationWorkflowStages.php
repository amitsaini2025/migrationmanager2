<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Visa Application workflow stages from the approved HTML checklist.
 *
 * Writes are limited to the Visa Application workflow. Other workflows keep
 * their own stage rows. Matters that currently point at a Visa Application
 * stage while belonging to another workflow are moved onto that workflow's
 * matching stage before the Visa Application list is replaced.
 */
class VisaApplicationWorkflowStages
{
    public const WORKFLOW_NAME = 'Visa Application';

    /**
     * @var list<int>
     */
    public const MATTER_TYPE_IDS = [31, 32, 33, 34, 35, 71, 117];

    /**
     * Matter type titles that should start on the Visa Application workflow.
     *
     * @return list<string>
     */
    public static function skilledVisaMatterTitles(): array
    {
        return [
            '189 Skilled - Independent - Points-tested',
            '189 - Skilled - Independent - New Zealand',
            '189 - Skilled - Independent - Hong Kong',
            '190 - Skilled - Nominated',
            '191 - Permanent Residence (Skilled Regional)',
            '191 - Permanent Residence (Skilled Regional) - Hong Kong',
            '491 - Skilled Work Regional (Provisional)',
        ];
    }

    /**
     * @return list<string>
     */
    public static function htmlStageNames(): array
    {
        return [
            'Nomination Decision',
            'Checklist & Initial Email Sent',
            'Agreement Signed & Payment Requested',
            'Documents & Payment Received',
            'Nomination Preparation',
            'Nomination Senior Verification',
            'Nomination Submitted',
            'Awaiting Nomination Outcome',
            'Visa Application Preparation',
            'Visa Senior Verification',
            'Visa Application Lodged',
            'Awaiting Decision',
            'Decision Received',
            'Ready to Close',
            'File Closed',
        ];
    }

    public static function isVisaApplicationWorkflowName(?string $workflowName): bool
    {
        return self::normalize($workflowName) === self::normalize(self::WORKFLOW_NAME);
    }

    public static function isSkilledVisaMatterType(?int $matterTypeId): bool
    {
        return $matterTypeId !== null && in_array($matterTypeId, self::MATTER_TYPE_IDS, true);
    }

    public static function workflowId(): ?int
    {
        return self::visaWorkflowId();
    }

    /**
     * Group headings from the Visa Application workflow HTML.
     *
     * @return array<string, string>
     */
    public static function stageGroupHeadings(): array
    {
        return [
            'Nomination Decision' => 'Start',
            'Checklist & Initial Email Sent' => 'Start',
            'Agreement Signed & Payment Requested' => 'Start',
            'Documents & Payment Received' => 'Start',
            'Nomination Preparation' => 'Part A: State nomination',
            'Nomination Senior Verification' => 'Part A: State nomination',
            'Nomination Submitted' => 'Part A: State nomination',
            'Awaiting Nomination Outcome' => 'Part A: State nomination',
            'Visa Application Preparation' => 'Part B: Visa application',
            'Visa Senior Verification' => 'Part B: Visa application',
            'Visa Application Lodged' => 'Part B: Visa application',
            'Awaiting Decision' => 'Part B: Visa application',
            'Decision Received' => 'Part B: Visa application',
            'Ready to Close' => 'Closure',
            'File Closed' => 'Closure',
        ];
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

    /**
     * Checklist items from the Visa Application workflow HTML, keyed by stage name.
     *
     * @return array<string, list<array{label: string, when: string|null}>>
     */
    public static function htmlChecklistDefinitions(): array
    {
        return [
            'Nomination Decision' => [
                ['label' => 'Visa subclass and pathway confirmed', 'when' => null],
                ['label' => 'Nomination requirement confirmed', 'when' => null],
            ],
            'Checklist & Initial Email Sent' => [
                ['label' => 'Document checklist sent', 'when' => null],
                ['label' => 'Cost agreement sent', 'when' => null],
                ['label' => 'First email sent', 'when' => null],
                ['label' => 'Follow-up date recorded', 'when' => null],
            ],
            'Agreement Signed & Payment Requested' => [
                ['label' => 'Cost agreement signed by client', 'when' => null],
                ['label' => 'Payment & outstanding documents requested', 'when' => null],
            ],
            'Documents & Payment Received' => [
                ['label' => 'Payment verified by accounts', 'when' => null],
                ['label' => 'Receipt issued and saved', 'when' => null],
                ['label' => 'All required documents received', 'when' => null],
                ['label' => 'Documents checked and filed', 'when' => null],
            ],
            'Nomination Preparation' => [
                ['label' => 'State nomination requirements checked', 'when' => null],
                ['label' => 'Nomination application drafted', 'when' => null],
                ['label' => 'Supporting documents ready', 'when' => null],
            ],
            'Nomination Senior Verification' => [
                ['label' => 'Points and occupation verified', 'when' => null],
                ['label' => 'Evidence verified', 'when' => null],
                ['label' => 'Corrections resolved / none required', 'when' => null],
                ['label' => 'Senior approval recorded', 'when' => null],
            ],
            'Nomination Submitted' => [
                ['label' => 'Nomination submitted', 'when' => null],
                ['label' => 'Nomination confirmation saved', 'when' => null],
                ['label' => 'Client notified in writing', 'when' => null],
            ],
            'Awaiting Nomination Outcome' => [
                ['label' => 'Nomination approval saved to file', 'when' => 'approved'],
                ['label' => 'Invitation to apply saved and lodge-by date recorded', 'when' => 'approved'],
                ['label' => 'Client notified in writing', 'when' => 'approved'],
                ['label' => 'Outcome letter saved to file', 'when' => 'nom_end'],
                ['label' => 'Client advised of outcome and options in writing', 'when' => 'nom_end'],
            ],
            'Visa Application Preparation' => [
                ['label' => 'Invitation and lodge-by date checked', 'when' => 'invited'],
                ['label' => 'Visa application forms drafted', 'when' => null],
                ['label' => 'Supporting documents ready for upload', 'when' => null],
                ['label' => 'Client approval recorded', 'when' => null],
            ],
            'Visa Senior Verification' => [
                ['label' => 'Application matches the points claimed in the EOI', 'when' => 'invited'],
                ['label' => 'Forms and documents verified', 'when' => null],
                ['label' => 'Corrections resolved / none required', 'when' => null],
                ['label' => 'Senior approval recorded', 'when' => null],
            ],
            'Visa Application Lodged' => [
                ['label' => 'Government fee paid', 'when' => null],
                ['label' => 'Visa application lodged', 'when' => null],
                ['label' => 'TRN and acknowledgement saved', 'when' => null],
                ['label' => 'Bridging visa checked / not applicable', 'when' => null],
                ['label' => 'Client notified in writing', 'when' => null],
            ],
            'Awaiting Decision' => [
                ['label' => 'Health examinations checked', 'when' => null],
                ['label' => 'Police checks checked', 'when' => null],
                ['label' => 'Application status checked', 'when' => null],
                ['label' => 'Decision notice received', 'when' => null],
            ],
            'Decision Received' => [
                ['label' => 'Decision letter saved to file', 'when' => null],
                ['label' => 'Grant letter and visa conditions sent to client', 'when' => 'granted'],
                ['label' => 'Review rights and deadline advised in writing', 'when' => 'refused'],
                ['label' => 'Client notified in writing', 'when' => null],
            ],
            'Ready to Close' => [
                ['label' => 'Records and confirmations filed', 'when' => null],
                ['label' => 'Outstanding actions resolved or accepted by handover owner', 'when' => null],
                ['label' => 'EOI / ROI workflow reopened', 'when' => 'reopen_eoi'],
                ['label' => 'Closing email prepared & sent', 'when' => null],
            ],
            'File Closed' => [
                ['label' => 'Client documents returned / handled per instructions', 'when' => null],
                ['label' => 'Records stored securely', 'when' => null],
                ['label' => 'Closure communication saved', 'when' => null],
            ],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function htmlChecklistItems(): array
    {
        $items = [];
        foreach (self::htmlChecklistDefinitions() as $stage => $definitions) {
            $items[$stage] = array_values(array_map(
                fn (array $definition) => $definition['label'],
                $definitions
            ));
        }

        return $items;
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
     * Pending-from labels and completion rules from the Visa Application workflow HTML.
     *
     * @return array<string, array{pending_from: string, completion_rule: string, file_note_section: bool}>
     */
    public static function htmlStageDisplay(): array
    {
        return [
            'Nomination Decision' => [
                'pending_from' => 'Senior migration agent',
                'completion_rule' => 'Choose the visa subclass and confirm whether state nomination is needed. If it is not needed, the file goes straight to the visa application after documents are received.',
                'file_note_section' => true,
            ],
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
            'Nomination Preparation' => [
                'pending_from' => 'Case officer',
                'completion_rule' => 'Check the state requirements, record the state deadline and draft the nomination application.',
                'file_note_section' => true,
            ],
            'Nomination Senior Verification' => [
                'pending_from' => 'Senior migration agent',
                'completion_rule' => 'A senior agent verifies the nomination before it is submitted.',
                'file_note_section' => true,
            ],
            'Nomination Submitted' => [
                'pending_from' => 'Team',
                'completion_rule' => 'Submit the nomination, save the confirmation and notify the client in writing.',
                'file_note_section' => true,
            ],
            'Awaiting Nomination Outcome' => [
                'pending_from' => 'State / territory',
                'completion_rule' => 'Monitor the nomination. Record the outcome when it arrives. Approved files move to the visa application.',
                'file_note_section' => true,
            ],
            'Visa Application Preparation' => [
                'pending_from' => 'Case officer',
                'completion_rule' => 'Check the invitation and lodge-by date, draft the visa forms and record the client’s approval.',
                'file_note_section' => true,
            ],
            'Visa Senior Verification' => [
                'pending_from' => 'Senior migration agent',
                'completion_rule' => 'A senior agent verifies the visa application before lodgement.',
                'file_note_section' => true,
            ],
            'Visa Application Lodged' => [
                'pending_from' => 'Team',
                'completion_rule' => 'Pay the government fee, lodge the visa application, save the acknowledgement and notify the client in writing.',
                'file_note_section' => true,
            ],
            'Awaiting Decision' => [
                'pending_from' => 'Department of Home Affairs',
                'completion_rule' => 'Monitor health, police checks and application status until the Department decides.',
                'file_note_section' => true,
            ],
            'Decision Received' => [
                'pending_from' => 'Team',
                'completion_rule' => 'Record the decision and advise the client in writing. For a refusal, record the review deadline from the decision letter.',
                'file_note_section' => true,
            ],
            'Ready to Close' => [
                'pending_from' => 'Team',
                'completion_rule' => 'File the final records, resolve or hand over open actions, then send the closing email.',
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

    public static function subclassForMatterTypeId(?int $matterTypeId): string
    {
        return match ($matterTypeId) {
            31, 32, 33 => '189',
            34 => '190',
            35, 117 => '191',
            71 => '491',
            default => '',
        };
    }

    public static function defaultNominationForMatterTypeId(?int $matterTypeId): string
    {
        return in_array($matterTypeId, [34, 71], true) ? 'Needed' : 'Not needed';
    }

    /**
     * Add the HTML checklist templates to the Visa Application workflow only,
     * then copy them onto the skilled visa matters that already use that workflow.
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

        $workflowId = self::visaWorkflowId();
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

        if (! Schema::hasTable('client_matters') || ! Schema::hasTable('cp_doc_checklists')) {
            return;
        }

        DB::table('client_matters')
            ->where('workflow_id', $workflowId)
            ->whereIn('sel_matter_id', self::MATTER_TYPE_IDS)
            ->orderBy('id')
            ->select('id')
            ->chunkById(100, function ($matters) {
                foreach ($matters as $matter) {
                    WorkflowStageChecklistSync::ensureSeededForMatter((int) $matter->id);
                }
            });
    }

    public static function mapOldStageToHtml(?string $stageName): string
    {
        $normalized = self::normalize($stageName);

        return match ($normalized) {
            'nomination decision' => 'Nomination Decision',
            'checklist & initial email sent',
            'checklist',
            'cost agreement, form 956 and first email sent',
            'cost agreement, form 956 and first email sent1' => 'Checklist & Initial Email Sent',
            'cost agreement, form 956 received',
            'agreement signed & payment requested',
            'pending documents and payment requested' => 'Agreement Signed & Payment Requested',
            'documents & payment received' => 'Documents & Payment Received',
            'documents completed and preparing for lodgement' => 'Visa Application Preparation',
            'nomination preparation' => 'Nomination Preparation',
            'verification: payment, service agreement, forms' => 'Visa Senior Verification',
            'nomination senior verification' => 'Nomination Senior Verification',
            'nomination submitted' => 'Nomination Submitted',
            'awaiting nomination outcome' => 'Awaiting Nomination Outcome',
            'ready for lodgement/draft application sent for confirmation',
            'draft application confirmation received',
            'visa application preparation' => 'Visa Application Preparation',
            'visa senior verification' => 'Visa Senior Verification',
            'application lodged',
            'visa application lodged' => 'Visa Application Lodged',
            'immi request received',
            'awaiting decision' => 'Awaiting Decision',
            'decision received' => 'Decision Received',
            'ready to close' => 'Ready to Close',
            'file closed' => 'File Closed',
            default => 'Nomination Decision',
        };
    }

    /**
     * Map a Visa Application stage name onto a stage that exists on another workflow.
     *
     * @param  list<string>  $targetStageNames
     */
    public static function mapVisaStageOntoWorkflow(?string $visaStageName, array $targetStageNames): ?string
    {
        $normalizedTargets = [];
        foreach ($targetStageNames as $targetStageName) {
            $normalizedTargets[self::normalize($targetStageName)] = $targetStageName;
        }

        $visaNormalized = self::normalize($visaStageName);
        if ($visaNormalized !== '' && isset($normalizedTargets[$visaNormalized])) {
            return $normalizedTargets[$visaNormalized];
        }

        $aliases = [
            'nomination decision' => ['checklist'],
            'checklist & initial email sent' => [
                'checklist',
                'checklist & agreement sent',
                'cost agreement, form 956 and first email sent1',
            ],
            'agreement signed & payment requested' => [
                'cost agreement, form 956 received',
                'cost agreement signed',
            ],
            'documents & payment received' => [
                'pending documents and payment requested',
                'full payment received',
            ],
            'visa application preparation' => [
                'documents completed and preparing for lodgement',
                'ready for lodgement/draft application sent for confirmation',
            ],
            'visa senior verification' => [
                'verification: payment, service agreement, forms',
            ],
            'visa application lodged' => [
                'application lodged',
            ],
            'awaiting decision' => [
                'immi request received',
                'awaiting outcome',
            ],
        ];

        foreach ($aliases[$visaNormalized] ?? [] as $alias) {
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

        $workflowId = self::visaWorkflowId();
        if (! $workflowId) {
            return;
        }

        DB::transaction(function () use ($workflowId) {
            self::moveForeignPointersOffVisaStages($workflowId);

            if (self::visaWorkflowAlreadyHasHtmlStages($workflowId)) {
                return;
            }

            $oldStages = DB::table('workflow_stages')
                ->where('workflow_id', $workflowId)
                ->orderByRaw('COALESCE(sort_order, id) ASC')
                ->get(['id', 'name']);

            $newStageIdsByName = self::insertHtmlStages($workflowId);
            self::remapVisaWorkflowMatters($workflowId, $oldStages, $newStageIdsByName);
            self::remapVisaChecklistRows($oldStages, $newStageIdsByName);
            self::remapVisaFileNotes($oldStages, $newStageIdsByName);
            self::deleteUnusedOldVisaStages($workflowId, $oldStages->pluck('id')->all());
        });
    }

    private static function visaWorkflowId(): ?int
    {
        $id = DB::table('workflows')
            ->whereRaw('LOWER(TRIM(name)) = ?', [self::normalize(self::WORKFLOW_NAME)])
            ->value('id');

        return $id ? (int) $id : null;
    }

    private static function visaWorkflowAlreadyHasHtmlStages(int $workflowId): bool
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

    private static function moveForeignPointersOffVisaStages(int $visaWorkflowId): void
    {
        $visaStages = DB::table('workflow_stages')
            ->where('workflow_id', $visaWorkflowId)
            ->get(['id', 'name'])
            ->keyBy('id');

        if ($visaStages->isEmpty()) {
            return;
        }

        $visaStageIds = $visaStages->keys()->all();

        $foreignMatters = DB::table('client_matters')
            ->whereIn('workflow_stage_id', $visaStageIds)
            ->where(function ($query) use ($visaWorkflowId) {
                $query->whereNull('workflow_id')
                    ->orWhere('workflow_id', '!=', $visaWorkflowId);
            })
            ->get(['id', 'workflow_id', 'workflow_stage_id']);

        foreach ($foreignMatters as $matter) {
            $targetWorkflowId = $matter->workflow_id ? (int) $matter->workflow_id : self::generalWorkflowId();
            if (! $targetWorkflowId) {
                continue;
            }

            $oldStageName = (string) ($visaStages[$matter->workflow_stage_id]->name ?? '');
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
            ->whereIn('c.wf_stage_id', $visaStageIds)
            ->where(function ($query) use ($visaWorkflowId) {
                $query->whereNull('cm.workflow_id')
                    ->orWhere('cm.workflow_id', '!=', $visaWorkflowId);
            })
            ->get(['c.id', 'c.wf_stage', 'c.wf_stage_id', 'cm.workflow_id']);

        foreach ($foreignChecklists as $checklist) {
            $targetWorkflowId = $checklist->workflow_id ? (int) $checklist->workflow_id : self::generalWorkflowId();
            if (! $targetWorkflowId) {
                continue;
            }

            $oldStageName = (string) ($visaStages[$checklist->wf_stage_id]->name ?? $checklist->wf_stage);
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
    private static function remapVisaWorkflowMatters(int $workflowId, $oldStages, array $newStageIdsByName): void
    {
        $oldNamesById = $oldStages->pluck('name', 'id');
        $firstNewStageId = $newStageIdsByName[self::htmlStageNames()[0]];

        $matters = DB::table('client_matters')
            ->where('workflow_id', $workflowId)
            ->get(['id', 'workflow_stage_id']);

        foreach ($matters as $matter) {
            $oldName = (string) ($oldNamesById[$matter->workflow_stage_id] ?? '');
            $newName = self::mapOldStageToHtml($oldName !== '' ? $oldName : null);
            $newStageId = $newStageIdsByName[$newName] ?? $firstNewStageId;

            DB::table('client_matters')
                ->where('id', $matter->id)
                ->where('workflow_id', $workflowId)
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
    private static function remapVisaChecklistRows($oldStages, array $newStageIdsByName): void
    {
        if (! Schema::hasTable('cp_doc_checklists')) {
            return;
        }

        $oldIds = $oldStages->pluck('id')->all();
        $oldNamesById = $oldStages->pluck('name', 'id');

        $rows = DB::table('cp_doc_checklists as c')
            ->leftJoin('client_matters as cm', 'c.client_matter_id', '=', 'cm.id')
            ->whereIn('c.wf_stage_id', $oldIds)
            ->where('cm.workflow_id', self::visaWorkflowId())
            ->get(['c.id', 'c.wf_stage', 'c.wf_stage_id']);

        foreach ($rows as $row) {
            $oldName = (string) ($oldNamesById[$row->wf_stage_id] ?? $row->wf_stage);
            $newName = self::mapOldStageToHtml($oldName);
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
    private static function remapVisaFileNotes($oldStages, array $newStageIdsByName): void
    {
        if (! Schema::hasTable('workflow_file_notes')) {
            return;
        }

        $oldIds = $oldStages->pluck('id')->all();
        $oldNamesById = $oldStages->pluck('name', 'id');

        $notes = DB::table('workflow_file_notes as n')
            ->leftJoin('client_matters as cm', 'n.client_matter_id', '=', 'cm.id')
            ->whereIn('n.workflow_stage_id', $oldIds)
            ->where('cm.workflow_id', self::visaWorkflowId())
            ->get(['n.id', 'n.client_matter_id', 'n.workflow_stage_id']);

        foreach ($notes as $note) {
            $oldName = (string) ($oldNamesById[$note->workflow_stage_id] ?? '');
            $newName = self::mapOldStageToHtml($oldName);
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
    private static function deleteUnusedOldVisaStages(int $workflowId, array $oldStageIds): void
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

    private static function matchingStageIdForWorkflow(int $workflowId, string $visaStageName): ?int
    {
        $stage = self::matchingStageForWorkflow($workflowId, $visaStageName);

        return $stage ? (int) $stage->id : null;
    }

    private static function matchingStageForWorkflow(int $workflowId, string $visaStageName): ?object
    {
        $stages = DB::table('workflow_stages')
            ->where('workflow_id', $workflowId)
            ->orderByRaw('COALESCE(sort_order, id) ASC')
            ->get(['id', 'name']);

        if ($stages->isEmpty()) {
            return null;
        }

        $targetName = self::mapVisaStageOntoWorkflow($visaStageName, $stages->pluck('name')->all());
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
