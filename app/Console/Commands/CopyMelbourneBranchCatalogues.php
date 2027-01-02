<?php

namespace App\Console\Commands;

use App\Services\BranchCatalogueCopy;
use Illuminate\Console\Command;

class CopyMelbourneBranchCatalogues extends Command
{
    protected $signature = 'branch:copy-melbourne-catalogues
                            {--dry-run : Report copies without writing}';

    protected $description = 'Give Melbourne its own copies of the current shared catalogues and files';

    public function handle(BranchCatalogueCopy $copy): int
    {
        $dryRun = (bool) $this->option('dry-run');
        if ($dryRun) {
            $this->warn('Dry run: no catalogue rows or files will be written.');
        }

        $results = $copy->assignCurrentCataloguesToMelbourne($dryRun);
        if (($results['melbourne']['missing'] ?? false) === true) {
            $this->error('Melbourne branch was not found.');

            return self::FAILURE;
        }

        foreach ($results as $name => $result) {
            $this->line($name.': assigned '.$result['assigned'].', copied '.$result['copied'].', skipped '.$result['skipped'].($result['missing'] ? ', source missing' : ''));
        }

        return self::SUCCESS;
    }
}
