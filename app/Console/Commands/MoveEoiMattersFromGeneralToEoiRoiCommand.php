<?php

namespace App\Console\Commands;

use App\Support\MoveEoiMattersFromGeneralToEoiRoi;
use Illuminate\Console\Command;

class MoveEoiMattersFromGeneralToEoiRoiCommand extends Command
{
    protected $signature = 'crm:move-eoi-matters-from-general-to-eoi-roi
                            {--commit : Write workflow, stage, checklist, and activity changes. Omit this for a dry run}
                            {--force : Skip the confirmation prompt when using --commit}';

    protected $description = 'Move Expression Of Interest client matters on General to the EOI /ROI workflow at Checklist & Initial Email Sent. Dry run unless --commit is passed.';

    public function handle(): int
    {
        $workflowId = MoveEoiMattersFromGeneralToEoiRoi::eoiWorkflowId();
        $stageId = $workflowId
            ? MoveEoiMattersFromGeneralToEoiRoi::targetStageId($workflowId)
            : null;

        if (! $workflowId || ! $stageId) {
            $this->error('EOI /ROI workflow or Checklist & Initial Email Sent stage was not found.');

            return self::FAILURE;
        }

        $matters = MoveEoiMattersFromGeneralToEoiRoi::mattersToMove();
        $total = count($matters);

        $this->info('EOI /ROI workflow ID: '.$workflowId);
        $this->info('Checklist & Initial Email Sent stage ID: '.$stageId);
        $this->info('Client matters in scope: '.$total);

        if ($total === 0) {
            $this->info('No matching client matters found.');

            return self::SUCCESS;
        }

        foreach (array_slice($matters, 0, 15) as $matter) {
            $this->line($this->previewLine($matter));
        }

        if ($total > 15) {
            $this->line('And '.($total - 15).' more matters.');
        }

        if (! $this->option('commit')) {
            $this->info('Dry run only. Nothing was written. Pass --commit to move these matters and log activities.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Move '.$total.' Expression Of Interest matter(s) from General to EOI /ROI / Checklist & Initial Email Sent and log an activity on each client?', false)) {
            $this->warn('Nothing was written.');

            return self::SUCCESS;
        }

        $result = MoveEoiMattersFromGeneralToEoiRoi::apply();

        $this->info('Moved '.$result['moved'].'. Skipped '.$result['skipped'].'. Failed '.$result['failed'].'.');

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function previewLine(object $matter): string
    {
        $matterNo = trim((string) ($matter->client_unique_matter_no ?? '')) ?: 'no matter no';
        $workflow = trim((string) ($matter->workflow_name ?? '')) ?: 'none';
        $stage = trim((string) ($matter->stage_name ?? '')) ?: 'none';

        return 'Matter '.$matter->id.' / client '.$matter->client_id.' / '.$matterNo.' / '.$workflow.' / '.$stage;
    }
}
