<?php

namespace App\Console\Commands;

use App\Support\MoveSkilledVisaMattersToVisaApplication;
use Illuminate\Console\Command;

class MoveSkilledVisaMattersToVisaApplicationCommand extends Command
{
    protected $signature = 'crm:move-skilled-visa-matters-to-visa-application
                            {--commit : Write workflow, stage, checklist, and activity changes. Omit this for a dry run}
                            {--force : Skip the confirmation prompt when using --commit}';

    protected $description = 'Move 189/190/191/491 client matters to the Visa Application workflow at Nomination Decision. Dry run unless --commit is passed.';

    public function handle(): int
    {
        $workflowId = MoveSkilledVisaMattersToVisaApplication::visaWorkflowId();
        $stageId = $workflowId
            ? MoveSkilledVisaMattersToVisaApplication::nominationDecisionStageId($workflowId)
            : null;

        if (! $workflowId || ! $stageId) {
            $this->error('Visa Application workflow or Nomination Decision stage was not found.');

            return self::FAILURE;
        }

        $matters = MoveSkilledVisaMattersToVisaApplication::mattersToMove();
        $total = count($matters);

        $this->info('Visa Application workflow ID: '.$workflowId);
        $this->info('Nomination Decision stage ID: '.$stageId);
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

        if (! $this->option('force') && ! $this->confirm('Move '.$total.' skilled visa matter(s) to Visa Application / Nomination Decision and log an activity on each client?', false)) {
            $this->warn('Nothing was written.');

            return self::SUCCESS;
        }

        $result = MoveSkilledVisaMattersToVisaApplication::apply();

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
