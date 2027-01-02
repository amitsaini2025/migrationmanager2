<?php

namespace App\Console\Commands;

use App\Services\VisaAgreementTemplateLocator;
use Illuminate\Console\Command;

class CopyMelbourneAgreementTemplates extends Command
{
    protected $signature = 'agreements:copy-melbourne-templates
                            {--force : Overwrite agreement documents that already exist in a branch folder}
                            {--dry-run : Report copies without writing files}';

    protected $description = 'Copy the current Melbourne cost agreement documents into each branch folder';

    public function handle(VisaAgreementTemplateLocator $locator): int
    {
        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');
        $sourceFiles = $locator->melbourneSourceFiles();

        if ($sourceFiles === []) {
            $this->error('No Melbourne agreement documents found in '.$locator->templatesRoot().' or '.$locator->branchDirectory(VisaAgreementTemplateLocator::MELBOURNE_SLUG).'.');
            $this->line('Place the current Melbourne DOCX templates in storage/app/templates, then run this command again.');

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->warn('Dry run: no files will be copied.');
        }

        $this->info('Melbourne source files: '.count($sourceFiles));

        $failed = false;
        foreach ($locator->branchSlugsForCopy() as $slug) {
            $result = $locator->copyMelbourneTemplatesToBranch($slug, $force, $dryRun);
            if ($result['missing_source']) {
                $failed = true;
                $this->error($slug.': Melbourne source documents are missing.');

                continue;
            }

            $this->line($slug.': copied '.count($result['copied']).', skipped '.count($result['skipped']));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
