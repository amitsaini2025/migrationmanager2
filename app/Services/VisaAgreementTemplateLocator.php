<?php

namespace App\Services;

use App\Models\Branch;
use App\Support\BranchOffice;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Finds visa / cost agreement DOCX templates for a branch.
 *
 * Current shared files in storage/app/templates are treated as the Melbourne set.
 * After copying, each branch keeps its own folder and can edit those files later.
 */
class VisaAgreementTemplateLocator
{
    public const MELBOURNE_SLUG = 'melbourne';

    /**
     * @var list<string>
     */
    public const DEFAULT_BRANCH_SLUGS = ['melbourne', 'adelaide', 'sydney'];

    public function __construct(private ?string $templatesRoot = null) {}

    public function templatesRoot(): string
    {
        return $this->templatesRoot ?? storage_path('app/templates');
    }

    public function slugForOfficeName(?string $officeName): string
    {
        $slug = Str::slug((string) $officeName);

        return $slug !== '' ? $slug : self::MELBOURNE_SLUG;
    }

    public function slugForOfficeId(?int $officeId): string
    {
        if ($officeId !== null && $officeId > 0 && Schema::hasTable('branches')) {
            $name = Branch::query()->whereKey($officeId)->value('office_name');
            if (is_string($name) && trim($name) !== '') {
                return $this->slugForOfficeName($name);
            }
        }

        return self::MELBOURNE_SLUG;
    }

    public function branchDirectory(string $branchSlug): string
    {
        return $this->templatesRoot().DIRECTORY_SEPARATOR.$this->slugForOfficeName($branchSlug);
    }

    public function existingPath(string $basename, ?int $officeId = null): ?string
    {
        return $this->existingPathForSlug($basename, $this->slugForOfficeId($officeId));
    }

    public function existingPathForSlug(string $basename, string $branchSlug): ?string
    {
        $safeBasename = $this->safeBasename($basename);
        if ($safeBasename === null) {
            return null;
        }

        foreach ($this->candidatePaths($safeBasename, $branchSlug) as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function melbourneSourceFiles(): array
    {
        $fromMelbourneFolder = $this->docxFilesIn($this->branchDirectory(self::MELBOURNE_SLUG));
        if ($fromMelbourneFolder !== []) {
            return $fromMelbourneFolder;
        }

        return $this->docxFilesIn($this->templatesRoot());
    }

    /**
     * Copy the Melbourne agreement documents into one branch folder.
     *
     * @return array{copied: list<string>, skipped: list<string>, missing_source: bool}
     */
    public function copyMelbourneTemplatesToBranch(string $branchSlug, bool $force = false, bool $dryRun = false): array
    {
        $slug = $this->slugForOfficeName($branchSlug);
        $sourceFiles = $this->melbourneSourceFiles();
        $copied = [];
        $skipped = [];

        if ($sourceFiles === []) {
            return [
                'copied' => [],
                'skipped' => [],
                'missing_source' => true,
            ];
        }

        $destinationDir = $this->branchDirectory($slug);
        if (! $dryRun && ! is_dir($destinationDir)) {
            mkdir($destinationDir, 0755, true);
        }

        foreach ($sourceFiles as $sourcePath) {
            $basename = basename($sourcePath);
            $destinationPath = $destinationDir.DIRECTORY_SEPARATOR.$basename;

            if (is_file($destinationPath) && ! $force) {
                $skipped[] = $basename;

                continue;
            }

            if (! $dryRun && ! @copy($sourcePath, $destinationPath)) {
                $skipped[] = $basename;

                continue;
            }

            $copied[] = $basename;
        }

        return [
            'copied' => $copied,
            'skipped' => $skipped,
            'missing_source' => false,
        ];
    }

    /**
     * @return list<string>
     */
    public function branchSlugsForCopy(): array
    {
        $slugs = self::DEFAULT_BRANCH_SLUGS;

        foreach (BranchOffice::workingOffices() as $branch) {
            $slugs[] = $this->slugForOfficeName((string) $branch->office_name);
        }

        $slugs = array_values(array_unique($slugs));
        sort($slugs);

        return $slugs;
    }

    /**
     * @return list<string>
     */
    private function candidatePaths(string $basename, string $branchSlug): array
    {
        $slug = $this->slugForOfficeName($branchSlug);
        $paths = [
            $this->branchDirectory($slug).DIRECTORY_SEPARATOR.$basename,
        ];

        if ($slug !== self::MELBOURNE_SLUG) {
            $paths[] = $this->branchDirectory(self::MELBOURNE_SLUG).DIRECTORY_SEPARATOR.$basename;
        }

        $paths[] = $this->templatesRoot().DIRECTORY_SEPARATOR.$basename;

        return $paths;
    }

    /**
     * @return list<string>
     */
    private function docxFilesIn(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $files = glob($directory.DIRECTORY_SEPARATOR.'*.docx') ?: [];
        $files = array_values(array_filter($files, 'is_file'));
        sort($files);

        return $files;
    }

    private function safeBasename(string $basename): ?string
    {
        if ($basename === '' || str_contains($basename, '..') || str_contains($basename, '/') || str_contains($basename, '\\')) {
            return null;
        }

        $safe = basename($basename);
        if ($safe === '' || $safe === '.' || $safe === '..' || $safe !== $basename) {
            return null;
        }

        return $safe;
    }
}
