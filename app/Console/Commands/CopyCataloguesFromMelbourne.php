<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Services\BranchCatalogueCopy;
use App\Support\BranchOffice;
use Illuminate\Console\Command;

class CopyCataloguesFromMelbourne extends Command
{
    protected $signature = 'branch:copy-catalogues-from-melbourne
                            {--branch= : Adelaide, Sydney, or another working branch name}
                            {--all : Copy to every working branch except Melbourne}
                            {--force : Overwrite copies that already exist}
                            {--dry-run : Report copies without writing}';

    protected $description = 'Copy Melbourne catalogues and files into another branch';

    public function handle(BranchCatalogueCopy $copy): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $all = (bool) $this->option('all');
        $branchName = trim((string) $this->option('branch'));

        if (! $all && $branchName === '') {
            $this->error('Pass --branch=Adelaide, --branch=Sydney, or --all.');

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->warn('Dry run: no catalogue rows or files will be written.');
        }

        $targets = $all
            ? BranchOffice::workingOffices()->filter(
                fn (Branch $branch) => strtoupper((string) $branch->office_name) !== 'MELBOURNE'
            )
            : BranchOffice::workingOffices()->filter(
                fn (Branch $branch) => strcasecmp((string) $branch->office_name, $branchName) === 0
            );

        if ($targets->isEmpty()) {
            $this->error('No matching working branch was found.');

            return self::FAILURE;
        }

        foreach ($targets as $target) {
            $this->info('Copying Melbourne catalogues to '.$target->office_name);
            $results = $copy->copyMelbourneCataloguesToBranch((int) $target->id, $force, $dryRun);
            foreach ($results as $name => $result) {
                $this->line('  '.$name.': copied '.$result['copied'].', skipped '.$result['skipped'].($result['missing'] ? ', source missing' : ''));
            }
        }

        return self::SUCCESS;
    }
}
